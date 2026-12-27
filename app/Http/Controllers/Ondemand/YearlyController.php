<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Ondemand\OndemandForecastMark;
use App\Models\Ondemand\OndemandTicket;
use App\Services\Ondemand\Access;
use App\Services\Ondemand\PastSearch;
use App\Services\Ondemand\YearlySchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** 年間予定と可変カレンダー。閲覧の人は見るだけ(金額と引き継ぎメモは渡さない) */
class YearlyController extends Controller
{
    use AuthorizesOndemand;

    public function __construct(private YearlySchedule $schedule) {}

    public function index(Request $request)
    {
        $companyId = $this->ondemandViewCompanyId($request->user());
        $canManage = Access::level($request->user()) === Access::MANAGE;
        $today = $this->today();
        // 開いたときは、1か月先の年と月
        $ahead = $today->addDays(30);
        $years = [$today->year, $today->year + 1];
        $year = (int) $request->input('year', $ahead->year);
        $year = in_array($year, $years, true) ? $year : $ahead->year;

        $data = $this->schedule->build($companyId, $year, $today);
        if (! $canManage) {
            $data['rows'] = array_map(function (array $row) {
                unset($row['base']['amount'], $row['base']['ref'], $row['memo']);

                return $row;
            }, $data['rows']);
        }

        return inertia('Ondemand/Yearly/Index', $data + [
            'year' => $year,
            'years' => $years,
            'month' => $year === $ahead->year ? $ahead->month : 1,
            'canManage' => $canManage,
        ]);
    }

    /** 選んだ予測をボードの入稿予定に入れる */
    public function register(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'keys' => ['required', 'array', 'min:1', 'max:200'],
            'keys.*' => ['required', 'string', 'max:100'],
        ]);
        $keys = array_flip($data['keys']);
        $rows = $this->schedule->build($companyId, (int) $data['year'], $this->today())['rows'];
        // すでにボードにある・今年の実績がある・今年は来ないものは入れない
        $targets = array_filter($rows, fn ($row) => isset($keys[$row['key']]) && $row['state'] === 'open');

        DB::transaction(function () use ($targets, $companyId, $request) {
            foreach ($targets as $row) {
                $previous = '前回: '.str_replace('-', '/', $row['base']['date']).'（年間予定から登録）';
                $ticket = OndemandTicket::create([
                    'company_id' => $companyId,
                    'user_id' => $request->user()->id,
                    'title' => mb_substr($row['title'], 0, 255),
                    'client_name' => mb_substr($row['client'], 0, 255),
                    'memo' => trim($row['memo']."\n".$previous),
                    'delivery_date' => $row['date'],
                    'status' => OndemandTicket::STATUS_SCHEDULED,
                    'is_forecast' => true,
                    'forecast_amount' => $row['base']['amount'],
                ]);
                $this->mark($companyId, $row['key'], OndemandForecastMark::REGISTERED, $ticket->id, $request->user()->id);
            }
        });

        $count = count($targets);
        $skipped = count($keys) - $count;

        return back()->with('success', $count.'件をボードの入稿予定に入れました。'.($skipped > 0 ? $skipped.'件は登録済みなどのため入れませんでした。' : ''));
    }

    /** 「今年は来ない」にする・戻す */
    public function skip(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $request->validate([
            'key' => ['required', 'string', 'regex:/^[0-9a-f]{40}\|[0-9a-f]{40}\|\d{4}-\d{2}-\d{2}$/'],
            'skip' => ['required', 'boolean'],
        ]);
        if ($data['skip']) {
            $this->mark($companyId, $data['key'], OndemandForecastMark::SKIPPED, null, $request->user()->id);
        } else {
            [$client, $job, $date] = explode('|', $data['key']);
            OndemandForecastMark::where(['company_id' => $companyId, 'client_hash' => $client, 'job_hash' => $job])
                ->whereDate('base_date', $date)->where('status', OndemandForecastMark::SKIPPED)->delete();
        }

        return back();
    }

    /** 年間予定から入れた伝票から、前回の内容の見積を開く。取り込み直しても案件と日付で探し直す */
    public function estimate(Request $request, int $ticket, PastSearch $past)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $mark = OndemandForecastMark::where(['company_id' => $companyId, 'ticket_id' => $ticket])->first();
        abort_unless($mark, 404);
        $job = $past->collect($companyId)['jobs'][$mark->client_hash.'|'.$mark->job_hash] ?? null;
        $date = substr((string) $mark->base_date, 0, 10);
        $order = collect($job['orders'] ?? [])->first(fn ($o) => $o[1] === $date);
        abort_unless($order, 404, '前回の明細が見つかりません。');

        return redirect()->route('ondemand.sheet', ['past' => $order[0]]);
    }

    private function mark(int $companyId, string $key, string $status, ?int $ticketId, int $userId): void
    {
        [$client, $job, $date] = explode('|', $key);
        $mark = OndemandForecastMark::where(['company_id' => $companyId, 'client_hash' => $client, 'job_hash' => $job])
            ->whereDate('base_date', $date)->first()
            ?? new OndemandForecastMark(['company_id' => $companyId, 'client_hash' => $client, 'job_hash' => $job, 'base_date' => $date]);
        $mark->fill(['status' => $status, 'ticket_id' => $ticketId, 'updated_by' => $userId])->save();
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Tokyo')->startOfDay();
    }
}
