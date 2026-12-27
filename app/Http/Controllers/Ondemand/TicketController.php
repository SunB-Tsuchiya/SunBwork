<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Concerns\NormalizesCsvEncoding;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Department;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandSheet;
use App\Models\Ondemand\OndemandTicket;
use App\Models\PrepresSalesRep;
use App\Models\User;
use App\Services\PrepressClientMatcher;
use App\Services\PrepressImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** スケジュールボードの伝票(登録・一覧・編集・CSV)。すべてオンデマンドの人だけが使える */
class TicketController extends Controller
{
    use AuthorizesOndemand;
    use NormalizesCsvEncoding;

    private const IMAGE_DIR = 'ondemand/tickets';

    private const IMAGE_RULES = ['file', 'mimes:jpg,jpeg,png,gif,webp,heic,heif,pdf', 'max:20480'];

    public function __construct(private PrepressImageService $imageService) {}

    public function index(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $q = (string) $request->input('q', '');
        $period = (string) $request->input('period', '');
        $hideCompleted = $request->boolean('hide_completed', true);

        $query = OndemandTicket::with(['user:id,name', 'worker:id,name', 'salesRepEntry:id,name,company'])
            ->where('company_id', $companyId)->orderByDesc('created_at');
        if ($q !== '') {
            $keyword = '%'.$q.'%';
            $query->where(function ($sub) use ($keyword) {
                foreach (['title', 'client_name', 'jobcode', 'memo', 'sales_rep'] as $column) {
                    $sub->orWhere($column, 'like', $keyword);
                }
            });
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', $period, $m)) {
            $query->whereYear('created_at', (int) $m[1])->whereMonth('created_at', (int) $m[2]);
        }
        if ($hideCompleted) {
            $query->whereNotIn('status', [OndemandTicket::STATUS_DELIVERED, OndemandTicket::STATUS_DELETED]);
        }

        $departments = Department::where('company_id', $companyId)->ondemand()->pluck('id');

        return inertia('Ondemand/Tickets/Index', [
            'tickets' => $query->get(),
            'statuses' => OndemandTicket::STATUS_LABELS,
            'workers' => User::whereIn('department_id', $departments)->where('is_ghost', false)->orderBy('name')->get(['id', 'name']),
            'monthOptions' => collect(range(0, 11))->map(function ($i) {
                $month = now()->startOfMonth()->subMonths($i);

                return ['value' => $month->format('Y-m'), 'label' => $month->format('Y年n月')];
            }),
            'q' => $q,
            'period' => $period,
            'hide_completed' => $hideCompleted,
        ]);
    }

    public function create(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $prefill = [];
        if ($request->filled('sheet')) {
            $sheet = OndemandSheet::where('company_id', $companyId)->where('code', (string) $request->input('sheet'))->first();
            if ($sheet) {
                $meta = json_decode($sheet->meta, true) ?: [];
                $text = fn (string $key): string => is_scalar($meta[$key] ?? null) ? mb_substr((string) $meta[$key], 0, 255) : '';
                $prefill = ['sheet_code' => $sheet->code, 'client_name' => $text('client'), 'title' => $text('title')];
            }
        }

        return $this->form($companyId, null, $prefill);
    }

    public function edit(Request $request, int $ticket)
    {
        $companyId = $this->ondemandCompanyId($request->user());

        return $this->form($companyId, $this->find($companyId, $ticket), []);
    }

    public function store(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $this->validated($request, $companyId, null);
        $image = $request->hasFile('image') ? $this->storeImage($request) : [];
        $ticket = OndemandTicket::create($data + $image + ['company_id' => $companyId, 'user_id' => $request->user()->id]);

        return redirect()->route('ondemand.board')->with('success', '伝票「'.$ticket->title.'」を登録しました。');
    }

    public function update(Request $request, int $ticket)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $row = $this->find($companyId, $ticket);
        $data = $this->validated($request, $companyId, $row);
        // 受注番号が入ったら、年間予定の「予定」の印を外す
        if (! empty($data['jobcode'])) {
            $data['is_forecast'] = false;
        }
        $previous = $row->image_path;
        if ($request->hasFile('image')) {
            $data += $this->storeImage($request);
        } elseif (! $request->boolean('keep_image')) {
            $data += ['image_path' => null, 'original_filename' => null];
        }
        $row->update($data);
        $this->deleteReplaced($row, $previous);

        return redirect()->route('ondemand.board')->with('success', '伝票「'.$row->title.'」を更新しました。');
    }

    /** ボードと詳細画面からの部分的な変更(状態・作業者・備考・色) */
    public function patch(Request $request, int $ticket)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $row = $this->find($companyId, $ticket);
        $data = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(array_keys(OndemandTicket::STATUS_LABELS))],
            'worker_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $companyId)],
            'memo' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'card_color' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);
        abort_if($data === [], 422, '保存する項目が指定されていません');
        $row->update($data);

        return response()->json(['ok' => true]);
    }

    public function updateImage(Request $request, int $ticket)
    {
        $row = $this->find($this->ondemandCompanyId($request->user()), $ticket);
        $request->validate(['image' => ['required', ...self::IMAGE_RULES]]);
        $previous = $row->image_path;
        $row->update($this->storeImage($request));
        $this->deleteReplaced($row, $previous);

        return response()->json(['ok' => true, 'image_url' => $row->image_url, 'image_path' => $row->image_path, 'original_filename' => $row->original_filename]);
    }

    /** 納品済みの列の削除モード: 一覧に記録を残して、画像だけ消す */
    public function archive(Request $request, int $ticket)
    {
        $row = $this->find($this->ondemandCompanyId($request->user()), $ticket);
        if ($row->status !== OndemandTicket::STATUS_DELIVERED) {
            return response()->json(['message' => '納品済みの伝票のみ削除できます。'], 422);
        }
        $previous = $row->image_path;
        $row->update(['status' => OndemandTicket::STATUS_DELETED, 'image_path' => null]);
        $this->deleteReplaced($row, $previous);

        return response()->noContent();
    }

    public function destroy(Request $request, int $ticket)
    {
        $row = $this->find($this->ondemandCompanyId($request->user()), $ticket);
        $previous = $row->image_path;
        $row->delete();
        if ($previous) {
            $this->imageService->delete($previous);
        }

        return response()->noContent();
    }

    public function downloadSample()
    {
        $rows = [
            ['行番号', '伝票番号', 'クライアント名', '案件名', '担当営業'],
            ['1', '2026-001', '得意先A株式会社', '〇〇パンフレット', '田中'],
            ['2', '2026-002', '得意先B', '△△チラシ', ''],
            ['3', '', '得意先C', '□□名刺', '佐藤'],
        ];
        $csv = '';
        foreach ($rows as $row) {
            $csv .= implode(',', array_map(fn ($v) => '"'.$v.'"', $row))."\r\n";
        }

        return response(mb_convert_encoding($csv, 'SJIS-win', 'UTF-8'), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="ondemand_tickets_sample.csv"',
        ]);
    }

    public function analyzeCsv(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $request->validate(['csv' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);

        // クライアントは過去の明細にある名前と合わせる
        $clients = $this->clientNames($companyId)->map(fn ($name) => (object) ['name' => $name]);
        $reps = PrepresSalesRep::orderBy('sort_order')->get(['id', 'name', 'company']);

        $path = $this->normalizeCsvToTemp($request->file('csv'));
        $handle = fopen($path, 'r');
        fgetcsv($handle); // 見出し行
        $rows = [];
        while (($line = fgetcsv($handle)) !== false && count($rows) < 500) {
            if (count($line) < 4) {
                continue;
            }
            [$jobcode, $client, $title, $rep] = array_map(
                fn ($i) => PrepressClientMatcher::cleanField($line[$i] ?? ''), [1, 2, 3, 4]
            );
            if ($jobcode === '' && $title === '') {
                continue;
            }
            $clientMatch = PrepressClientMatcher::match($client, $clients);
            $repMatch = PrepressClientMatcher::matchSalesRep($rep, $reps);
            $rows[] = [
                'jobcode' => $jobcode,
                'title' => $title,
                'raw_client_name' => $client,
                'client_name' => ($clientMatch['client'] ?? null)?->name ?? $client,
                'client_known' => isset($clientMatch['client']),
                'candidates' => array_map(fn ($c) => $c->name, $clientMatch['candidates'] ?? []),
                'sales_rep' => ($repMatch['rep'] ?? null)?->name ?? $rep,
                'sales_rep_id' => ($repMatch['rep'] ?? null)?->id,
            ];
        }
        fclose($handle);
        @unlink($path);

        $used = $this->usedJobcodes($companyId, array_column($rows, 'jobcode'));
        foreach ($rows as &$row) {
            $row['duplicate'] = $row['jobcode'] !== '' && isset($used[$row['jobcode']]);
            if ($row['jobcode'] !== '') {
                $used[$row['jobcode']] = true;
            }
        }
        unset($row);

        return response()->json(['rows' => $rows]);
    }

    public function importCsv(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.jobcode' => ['nullable', 'string', 'max:100'],
            'rows.*.title' => ['required', 'string', 'max:255'],
            'rows.*.client_name' => ['nullable', 'string', 'max:255'],
            'rows.*.sales_rep' => ['nullable', 'string', 'max:100'],
            'rows.*.sales_rep_id' => ['nullable', 'integer', 'exists:prepress_sales_reps,id'],
        ]);
        $used = $this->usedJobcodes($companyId, array_column($data['rows'], 'jobcode'));
        $imported = $skipped = 0;
        foreach ($data['rows'] as $row) {
            $jobcode = $row['jobcode'] ?? null;
            if ($jobcode !== null && isset($used[$jobcode])) {
                $skipped++;

                continue;
            }
            if ($jobcode !== null) {
                $used[$jobcode] = true;
            }
            OndemandTicket::create([
                'company_id' => $companyId,
                'user_id' => $request->user()->id,
                'jobcode' => $jobcode,
                'title' => $row['title'],
                'client_name' => $row['client_name'] ?? null,
                'sales_rep' => $row['sales_rep'] ?? null,
                'sales_rep_id' => $row['sales_rep_id'] ?? null,
                'status' => OndemandTicket::STATUS_SCHEDULED,
            ]);
            $imported++;
        }

        return response()->json(['imported' => $imported, 'skipped_dup' => $skipped]);
    }

    private function form(int $companyId, ?OndemandTicket $ticket, array $prefill)
    {
        return inertia('Ondemand/Tickets/Form', [
            'ticket' => $ticket,
            'prefill' => (object) $prefill,
            'statuses' => collect(OndemandTicket::STATUS_LABELS)->except(OndemandTicket::STATUS_DELETED),
            'clients' => $this->clientNames($companyId),
            'salesReps' => PrepresSalesRep::orderBy('sort_order')->get(['id', 'name', 'company']),
        ]);
    }

    private function clientNames(int $companyId)
    {
        return OndemandHistoryLine::query()->active($companyId)->toBase()->whereNotNull('client_name')
            ->distinct()->orderBy('client_name')->pluck('client_name');
    }

    private function find(int $companyId, int $id): OndemandTicket
    {
        return OndemandTicket::where('company_id', $companyId)->findOrFail($id);
    }

    private function validated(Request $request, int $companyId, ?OndemandTicket $ticket): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'jobcode' => ['nullable', 'string', 'max:100'],
            'client_name' => ['nullable', 'string', 'max:255'],
            'sales_rep' => ['nullable', 'string', 'max:100'],
            'sales_rep_id' => ['nullable', 'integer', 'exists:prepress_sales_reps,id'],
            'memo' => ['nullable', 'string', 'max:5000'],
            'submission_date' => ['nullable', 'date_format:Y/m/d'],
            'delivery_date' => ['nullable', 'date_format:Y/m/d'],
            'status' => ['required', Rule::in(array_keys(OndemandTicket::STATUS_LABELS))],
            'sheet_code' => ['nullable', 'string', Rule::exists(OndemandSheet::class, 'code')->where('company_id', $companyId)],
            'image' => ['nullable', ...self::IMAGE_RULES],
        ]);
        unset($data['image']);
        if (! empty($data['jobcode']) && isset($this->usedJobcodes($companyId, [$data['jobcode']], $ticket?->id)[$data['jobcode']])) {
            throw ValidationException::withMessages(['jobcode' => 'この伝票番号はすでに登録されています。']);
        }
        foreach (['submission_date', 'delivery_date'] as $key) {
            $data[$key] = empty($data[$key]) ? null : str_replace('/', '-', $data[$key]);
        }

        return $data;
    }

    private function usedJobcodes(int $companyId, array $jobcodes, ?int $exceptId = null): array
    {
        $jobcodes = array_values(array_filter($jobcodes, fn ($code) => (string) $code !== ''));
        if (! $jobcodes) {
            return [];
        }

        return OndemandTicket::where('company_id', $companyId)->whereIn('jobcode', $jobcodes)
            ->where('status', '!=', OndemandTicket::STATUS_DELETED)
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->pluck('jobcode')->flip()->all();
    }

    /** 画像の変換は製版と同じ仕組みを使い、置き場所だけオンデマンド用に移す */
    private function storeImage(Request $request): array
    {
        $meta = $this->imageService->convertAndStore($request->file('image'));
        if ($meta === null) {
            throw ValidationException::withMessages(['image' => '添付ファイルを画像に変換できませんでした。']);
        }
        $path = self::IMAGE_DIR.'/'.basename($meta['path']);
        Storage::disk('public')->move($meta['path'], $path);

        return ['image_path' => $path, 'original_filename' => $meta['original_filename']];
    }

    private function deleteReplaced(OndemandTicket $ticket, ?string $previous): void
    {
        if ($previous && $previous !== $ticket->image_path) {
            $this->imageService->delete($previous);
        }
    }
}
