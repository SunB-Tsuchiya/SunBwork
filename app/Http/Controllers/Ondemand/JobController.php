<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Ondemand\OndemandJobNote;
use App\Models\Ondemand\OndemandJobOverride;
use App\Services\Ondemand\JobCatalog;
use App\Services\Ondemand\PastSearch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;

class JobController extends Controller
{
    use AuthorizesOndemand;

    public function __construct(private JobCatalog $catalog, private PastSearch $search) {}

    public function index(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());

        return Inertia::render('Ondemand/Past/Index', $this->search->build($companyId, CarbonImmutable::today()));
    }

    /** 案件の引き継ぎメモを保存する。空にすると消す */
    public function note(Request $request, string $client, string $job)
    {
        $input = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        [$companyId, $data] = $this->load($request, $client);
        $this->jobOrders($data, $job);

        $key = ['company_id' => $companyId, 'client_hash' => $client, 'job_hash' => $job];
        $note = trim((string) ($input['note'] ?? ''));
        if ($note === '') {
            OndemandJobNote::where($key)->delete();
        } else {
            OndemandJobNote::updateOrCreate($key, ['note' => $note, 'updated_by' => $request->user()->id]);
        }

        return response()->json(['memo' => $this->search->notes($companyId)[$client.'|'.$job] ?? null]);
    }

    public function client(Request $request, string $client)
    {
        [, $data] = $this->load($request, $client);

        return Inertia::render('Ondemand/Clients/Show', [
            'client' => ['id' => $client, 'name' => $data['name']],
            'jobs' => $this->catalog->jobs($data['orders']),
        ]);
    }

    public function show(Request $request, string $client, string $job)
    {
        [$companyId, $data] = $this->load($request, $client);
        $orders = $this->jobOrders($data, $job);

        // 元にする回。指定がなければ直近
        $base = collect($orders)->firstWhere('ref', (int) $request->query('base')) ?? end($orders);

        return Inertia::render('Ondemand/Jobs/Show', [
            'client' => ['id' => $client, 'name' => $data['name']],
            'memo' => $this->search->notes($companyId)[$client.'|'.$job] ?? null,
            'job' => collect($this->catalog->jobs($orders))->first(),
            'orders' => array_reverse($orders),
            'base' => $base,
            'lines' => $this->catalog->trial($companyId, $data, $orders, $base),
            'otherJobs' => collect($this->catalog->jobs($data['orders']))->where('id', '!=', $job)
                ->map(fn ($j) => ['id' => $j['id'], 'name' => $j['name'], 'count' => $j['count']])
                ->sortBy('name')->values(),
        ]);
    }

    /** 別の案件を、この案件にまとめる */
    public function merge(Request $request, string $client, string $job)
    {
        $input = $request->validate(['source' => ['required', 'string', 'size:40']]);
        [$companyId, $data] = $this->load($request, $client);
        $this->jobOrders($data, $job);
        abort_if($input['source'] === $job, 422);

        $this->assign($request, $companyId, $client, $this->jobOrders($data, $input['source']), $job);
        $this->moveNote($companyId, $client, $input['source'], $job);

        return to_route('ondemand.jobs.show', [$client, $job])->with('success', '案件をまとめました。');
    }

    /** 選んだ品名を、別の案件に分ける */
    public function split(Request $request, string $client, string $job)
    {
        $input = $request->validate(['products' => ['required', 'array', 'min:1'], 'products.*' => ['string', 'size:40']]);
        [$companyId, $data] = $this->load($request, $client);
        $orders = $this->jobOrders($data, $job);

        $selected = array_values(array_filter($orders, fn ($o) => in_array($o['product_hash'], $input['products'], true)));
        if ($selected === [] || count($selected) === count($orders)) {
            return back()->withErrors(['products' => '一部の品名だけを選んでください。']);
        }

        $newJob = sha1('split|'.$selected[0]['product_hash']);
        if ($newJob === $job) {
            $newJob = sha1('split|'.$newJob);
        }
        $this->assign($request, $companyId, $client, $selected, $newJob);

        return to_route('ondemand.jobs.show', [$client, $job])->with('success', '案件を分けました。');
    }

    /** この案件の品名の、手作業のまとめ方を取り消す */
    public function reset(Request $request, string $client, string $job)
    {
        [$companyId, $data] = $this->load($request, $client);

        OndemandJobOverride::where('company_id', $companyId)->where('client_hash', $client)
            ->whereIn('product_hash', array_column($this->jobOrders($data, $job), 'product_hash'))
            ->delete();

        return to_route('ondemand.clients.show', $client)->with('success', '自動のまとめ方に戻しました。');
    }

    /** まとめた案件のメモは、まとめ先に移す(両方あれば、つなげる) */
    private function moveNote(int $companyId, string $client, string $from, string $to): void
    {
        $query = OndemandJobNote::where('company_id', $companyId)->where('client_hash', $client);
        $source = (clone $query)->where('job_hash', $from)->first();
        if (! $source) {
            return;
        }
        $target = (clone $query)->where('job_hash', $to)->first();
        if ($target) {
            $target->update(['note' => mb_substr($target->note."\n".$source->note, 0, 2000)]);
            $source->delete();
        } else {
            $source->update(['job_hash' => $to]);
        }
    }

    private function load(Request $request, string $client): array
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $this->catalog->client($companyId, $client);
        abort_unless($data, 404);

        return [$companyId, $data];
    }

    private function jobOrders(array $data, string $job): array
    {
        $orders = array_values(array_filter($data['orders'], fn ($o) => $o['job'] === $job));
        abort_if($orders === [], 404);

        return $orders;
    }

    private function assign(Request $request, int $companyId, string $client, array $orders, string $job): void
    {
        foreach (array_unique(array_column($orders, 'product_hash')) as $productHash) {
            OndemandJobOverride::updateOrCreate(
                ['company_id' => $companyId, 'client_hash' => $client, 'product_hash' => $productHash],
                ['job_hash' => $job, 'updated_by' => $request->user()->id]
            );
        }
    }
}
