<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Services\Ondemand\HistoryImporter;
use App\Services\Ondemand\SettlementHistory;
use App\Services\SalesAnalysis\Exceptions\SalesWorkbookException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** 作業明細の Excel の取り込み(売上分析と同じく、内容を確認してから確定する) */
class ImportController extends Controller
{
    use AuthorizesOndemand;

    private const DIR = 'ondemand_imports';

    private const TTL_MINUTES = 30;

    public function __construct(private HistoryImporter $importer, private SettlementHistory $settlements) {}

    public function index(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $years = OndemandHistoryLine::query()->active($companyId)->toBase()
            ->selectRaw('source_year as year, COUNT(*) as line_count, COUNT(DISTINCT order_number) as orders, '
                .'COUNT(DISTINCT CASE WHEN settlement_id IS NOT NULL THEN order_number END) as settled, MAX(plate_date) as last_date')
            ->groupBy('source_year')->orderByDesc('source_year')->get()
            ->map(fn ($r) => [
                'year' => (int) $r->year, 'lines' => (int) $r->line_count, 'orders' => (int) $r->orders,
                'settled' => (int) $r->settled, 'last' => substr((string) $r->last_date, 0, 10),
            ]);
        [$active, $previous] = $this->imports($companyId);

        return inertia('Ondemand/Imports/Index', [
            'years' => $years,
            'importedAt' => $active?->created_at?->timezone('Asia/Tokyo')->format('Y/m/d H:i'),
            // 直前の取り込みより新しいときだけ、取り消せる
            'canUndo' => $active && $previous && $active->id > $previous->id,
            'examples' => HistoryImporter::NAME_EXAMPLES,
        ]);
    }

    /** ファイルを読んで、今のデータとの違いを返す。まだ何も変えない */
    public function preview(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:12'],
            'files.*' => ['file', 'mimes:xlsx', 'max:10240'],
        ]);
        $this->allowLargeWork();
        $this->purge();

        $token = Str::random(40);
        $dir = self::DIR.'/'.$companyId.'/'.$token;
        $names = [];
        foreach (array_values($request->file('files')) as $i => $file) {
            $file->storeAs($dir, $i.'.xlsx', 'local');
            $names[] = basename($file->getClientOriginalName());
        }
        Storage::disk('local')->put($dir.'/names.json', json_encode($names, JSON_UNESCAPED_UNICODE));
        try {
            $files = $this->importer->readPeriods($this->files($dir));
        } catch (SalesWorkbookException $e) {
            Storage::disk('local')->deleteDirectory($dir);

            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            // 例外の文には行の値が入ることがあるため、画面には出さない
            Storage::disk('local')->deleteDirectory($dir);
            report($e);

            return response()->json(['message' => 'ファイルを読めませんでした。作業明細の xlsx かを確認してください。'], 422);
        }

        $excel = fn () => OndemandHistoryLine::query()->active($companyId)->whereNull('settlement_id');
        $known = $excel()->distinct()->pluck('order_number')->filter();
        $periods = [];
        foreach ($files as $file) {
            $current = $excel()->where('source_year', $file['year']);
            if ($file['from'] > 1 || $file['to'] < 12) {
                $current->whereBetween('plate_date', [
                    sprintf('%04d-%02d-01', $file['year'], $file['from']),
                    date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $file['year'], $file['to']))),
                ]);
            }
            $currentOrders = (clone $current)->distinct()->pluck('order_number')->filter();
            $fileOrders = collect($file['rows'])->pluck('order_number')->filter()->unique();
            $periods[] = [
                'name' => $file['name'],
                'label' => $this->label($file),
                'lines' => count($file['rows']),
                'orders' => $fileOrders->count(),
                'currentLines' => $current->count(),
                'currentOrders' => $currentOrders->count(),
                'newOrders' => $fileOrders->diff($known)->count(),
                'missingOrders' => $currentOrders->diff($fileOrders)->count(),
                'settled' => OndemandHistoryLine::query()->active($companyId)->whereNotNull('settlement_id')
                    ->whereIn('order_number', $fileOrders->values())->distinct()->count('order_number'),
            ];
        }

        return response()->json(['token' => $token, 'periods' => $periods]);
    }

    /** 確認した内容で取り込む。ファイル名の期間の外は、そのまま残す */
    public function store(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $request->validate(['token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{40}$/']]);
        $this->allowLargeWork();
        $dir = self::DIR.'/'.$companyId.'/'.$data['token'];
        $uploaded = $this->files($dir);
        if (! $uploaded) {
            return response()->json(['message' => '時間がたったため、もう一度ファイルを選んでください。'], 422);
        }
        try {
            $files = $this->importer->readPeriods($uploaded);
            $books = [];
            foreach ($files as $file) {
                $books[$file['year']] = array_merge($books[$file['year']] ?? [], $file['rows']);
            }
            $this->importer->replace($companyId, $books, $files);
        } catch (\Throwable $e) {
            report(new \RuntimeException('ondemand import failed: '.class_basename($e).' '.$e->getCode()));

            return response()->json(['message' => '取り込みに失敗しました。データは変わっていません。'], 422);
        } finally {
            Storage::disk('local')->deleteDirectory($dir);
        }
        $this->settlements->syncAll($companyId);

        return response()->json(['ok' => true]);
    }

    /** 直前の取り込みを取り消して、その前の状態に戻す */
    public function undo(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        [$active, $previous] = $this->imports($companyId);
        abort_unless($active && $previous && $active->id > $previous->id, 422, '取り消せる取り込みがありません。');
        $previous->getConnection()->transaction(function () use ($active, $previous) {
            $active->update(['is_active' => false]);
            $previous->update(['is_active' => true]);
        });
        $this->settlements->syncAll($companyId);

        return back()->with('success', '直前の取り込みを取り消しました。');
    }

    /** @return array{0: ?OndemandImport, 1: ?OndemandImport} 有効な取り込みと、もう1つ */
    private function imports(int $companyId): array
    {
        $all = OndemandImport::where('company_id', $companyId)->orderByDesc('id')->get();

        return [$all->firstWhere('is_active', true), $all->firstWhere('is_active', false)];
    }

    /** @return array<int, array{path: string, name: string}> 一時保存したファイルと、元のファイル名 */
    private function files(string $dir): array
    {
        $disk = Storage::disk('local');
        $names = json_decode((string) $disk->get($dir.'/names.json'), true) ?: [];
        $files = [];
        foreach ($names as $i => $name) {
            if ($disk->exists($dir.'/'.$i.'.xlsx')) {
                $files[] = ['path' => $disk->path($dir.'/'.$i.'.xlsx'), 'name' => $name];
            }
        }

        return $files;
    }

    private function label(array $period): string
    {
        $months = match (true) {
            $period['from'] === 1 && $period['to'] === 12 => '(1年分)',
            $period['from'] === $period['to'] => $period['from'].'月',
            default => $period['from'].'〜'.$period['to'].'月',
        };

        return $period['year'].'年'.$months;
    }

    private function allowLargeWork(): void
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);
    }

    /** 確定されなかったファイルは残さない */
    private function purge(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->directories(self::DIR) as $company) {
            foreach ($disk->directories($company) as $dir) {
                $files = $disk->files($dir);
                if (! $files || $disk->lastModified($files[0]) < time() - self::TTL_MINUTES * 60) {
                    $disk->deleteDirectory($dir);
                }
            }
        }
    }
}
