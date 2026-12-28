<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandPriceEntry;
use App\Models\Ondemand\OndemandPriceMaster;
use App\Models\Ondemand\OndemandPriceSetting;
use App\Services\Ondemand\PriceMaster;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** 単価マスター。オンデマンドの人だけが使える */
class PriceMasterController extends Controller
{
    use AuthorizesOndemand;

    public function __construct(private PriceMaster $prices) {}

    public function index(Request $request, SheetController $sheets)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $masters = OndemandPriceMaster::with('entries')->where('company_id', $companyId)
            ->orderByDesc('line_count')->orderBy('id')->get();
        // 見積画面の区分と項目の選択欄と同じ順に並べる
        $options = $sheets->options($companyId);
        $positions = $this->positions($options);
        $last = [count($options['sections']), 0, 0];
        $sizeRank = [];
        foreach ($options['works'] as $rank => [$item, $size]) {
            $sizeRank[$item.'|'.$size] ??= $rank;
        }
        $masters = $masters->sortBy(fn ($m) => [...($positions[$m->item_name] ?? $last), $sizeRank[$m->item_name.'|'.$m->format_size] ?? PHP_INT_MAX])->values();
        $mismatches = $this->prices->mismatches($companyId, $masters, $this->today());
        $months = OndemandPriceSetting::paperMonths($companyId);
        $recent = $this->prices->recentPaper($companyId, $months, $this->today());

        return inertia('Ondemand/Prices/Index', [
            'items' => $masters->map(fn ($m) => [
                'id' => $m->id, 'category' => $options['sections'][$positions[$m->item_name][0] ?? -1]['label'] ?? 'その他', 'item' => $m->item_name, 'size' => $m->format_size,
                'status' => $m->status, 'steady' => $m->steady, 'lines' => $m->line_count,
                'paper' => OndemandPriceSetting::isPaper($m->category), 'recent' => $recent[$m->work_hash] ?? null,
                'mismatches' => array_slice($mismatches[$m->id] ?? [], 0, 5),
                'mismatchCount' => count($mismatches[$m->id] ?? []),
                'entries' => $m->entries->sortByDesc(fn ($e) => substr((string) $e->valid_from, 0, 10))->values()->map(fn ($e) => [
                    'id' => $e->id, 'client' => $e->client_name, 'band' => $e->band, 'price' => $e->price,
                    'from' => substr((string) $e->valid_from, 0, 10),
                ]),
            ]),
            'clients' => OndemandHistoryLine::query()->active($companyId)->toBase()->whereNotNull('client_name')
                ->distinct()->orderBy('client_name')->pluck('client_name'),
            'today' => $this->today()->format('Y-m-d'),
            'paperMonths' => $months,
            'paperChoices' => OndemandPriceSetting::PAPER_MONTHS,
            'fromStart' => PriceMaster::FROM_START,
        ]);
    }

    /**
     * 項目名 => [区分の順, 1段目の順, 項目の順]。
     * 見積画面(sheet.html の levels)は、出力と用紙を1段目でまとめて出すので、同じようにまとめる。
     */
    private function positions(array $options): array
    {
        $positions = [];
        foreach ($options['sections'] as $s => $section) {
            $groups = [];
            foreach ($section['items'] as $i => $item) {
                $first = $item;
                if (str_contains($section['label'], '出力') && preg_match('/^(\dc\/\dc)\s*[（(].+?[）)]/u', $item, $m)) {
                    $first = $m[1];
                } elseif (str_contains($section['label'], '用紙')) {
                    if (preg_match('/^常備紙／(.+?)〈.+?〉/u', $item, $m)) {
                        $first = $m[1];
                    } elseif (preg_match('/^名刺常備紙／./u', $item)) {
                        $first = '名刺用紙';
                    } elseif (preg_match('/^色上質〈.+?〉/u', $item)) {
                        $first = '色上質';
                    }
                }
                $groups[$first] ??= count($groups);
                $positions[$item] = [$s, $groups[$first], $i];
            }
        }

        return $positions;
    }

    public function draft(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        set_time_limit(120);
        $count = $this->prices->draft($companyId, $request->user()->id, $this->today());

        return back()->with('success', $count ? $count.'項目の下書きを作りました。内容を確認してください。' : '新しく作る項目はありませんでした。');
    }

    /** 用紙の単価が参照する月数を変える */
    public function paperMonths(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $request->validate(['months' => ['required', 'integer', Rule::in(OndemandPriceSetting::PAPER_MONTHS)]]);
        OndemandPriceSetting::updateOrCreate(['company_id' => $companyId], ['paper_months' => (int) $data['months'], 'updated_by' => $request->user()->id]);

        return back();
    }

    public function status(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:2000'],
            'ids.*' => ['integer'],
            'status' => ['required', Rule::in([OndemandPriceMaster::UNCHECKED, OndemandPriceMaster::CONFIRMED, OndemandPriceMaster::FREE])],
        ]);
        OndemandPriceMaster::where('company_id', $companyId)->whereIn('id', $data['ids'])
            ->update(['status' => $data['status'], 'updated_by' => $request->user()->id]);

        return back();
    }

    public function storeEntry(Request $request, int $master)
    {
        $row = $this->find($this->ondemandCompanyId($request->user()), $master);
        $data = $request->validate([
            'client' => ['nullable', 'string', 'max:255'],
            'band' => ['required', 'integer', 'min:-1', 'max:6'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'from' => ['required', 'date_format:Y-m-d'],
        ]);
        $this->prices->put($row->id, trim((string) ($data['client'] ?? '')), (int) $data['band'], (float) $data['price'], $data['from'], $request->user()->id);

        return back();
    }

    public function destroyEntry(Request $request, int $master, int $entry)
    {
        $row = $this->find($this->ondemandCompanyId($request->user()), $master);
        OndemandPriceEntry::where('master_id', $row->id)->whereKey($entry)->delete();

        return back();
    }

    /** まとめて値上げ。apply がなければ、変更前後を返すだけ */
    public function raise(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:2000'],
            'ids.*' => ['integer'],
            'rate' => ['required', 'numeric', 'min:-50', 'max:200', 'not_in:0'],
            'unit' => ['required', 'numeric', Rule::in([0.01, 0.1, 1, 5, 10])],
            'rounding' => ['required', Rule::in(['round', 'ceil', 'floor'])],
            'from' => ['required', 'date_format:Y-m-d'],
            'apply' => ['required', 'boolean'],
        ]);
        $masters = OndemandPriceMaster::with('entries')->where('company_id', $companyId)->whereIn('id', $data['ids'])->get();
        $changes = $this->prices->raised($masters, (float) $data['rate'], (float) $data['unit'], $data['rounding'], $data['from']);
        if (! $data['apply']) {
            return response()->json(['changes' => $changes]);
        }
        foreach ($changes as $c) {
            $this->prices->put($c['master_id'], $c['client_name'], $c['band'], $c['after'], $data['from'], $request->user()->id);
        }

        return response()->json(['applied' => count($changes)]);
    }

    private function find(int $companyId, int $id): OndemandPriceMaster
    {
        return OndemandPriceMaster::where('company_id', $companyId)->findOrFail($id);
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Tokyo')->startOfDay();
    }
}
