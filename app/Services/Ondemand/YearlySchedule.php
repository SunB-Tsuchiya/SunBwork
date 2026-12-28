<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandForecastMark;
use App\Models\Ondemand\OndemandTicket;
use Carbon\CarbonImmutable;

/**
 * 年間予定: 過去の受注から、指定した年に来そうな案件を作る。
 * 日付は SB下版日(サン・ブレーンの手が離れた日)を1年ずらしたもの。納品予定日として使う。
 */
class YearlySchedule
{
    /** 2年続けての判定と、実績・ボードの伝票との突き合わせで、同じころとみなす日数 */
    private const NEAR_DAYS = 45;

    /** 同じ案件・同じ時期の表記で、この日数以内の受注は追加注文とみなして1件にする */
    private const SAME_DAYS = 14;

    /** 明細がまだ無い伝票は品名で見分ける。受験票でも発送だけのものは可変ではない */
    private const VARIABLE_WORD = '受験票';

    private const SHIPPING_WORD = '発送';

    public function __construct(private PastSearch $past) {}

    /**
     * @return array{rows: array<int, array>, extras: array<int, array>, dataUntil: string}
     *   rows は予測、extras は予測にない受験票の実績とボードの伝票
     */
    public function build(int $companyId, int $year, CarbonImmutable $today): array
    {
        $data = $this->past->collect($companyId);
        // 入力ミスの未来の日付に引っぱられないようにする
        $dataUntil = min($data['dataUntil'], $today->format('Y-m-d'));

        $rows = [];
        $extras = [];
        foreach ($data['jobs'] as $key => $job) {
            $client = $data['clients'][$job['c']];
            $predicted = $this->predict($job['orders'], $year, $dataUntil);
            $actuals = array_values(array_filter($job['orders'], fn ($o) => str_starts_with($o[1], $year.'-')));
            $used = [];
            foreach ($predicted as $p) {
                $actual = $this->nearest($actuals, $p['date'], $used);
                if ($actual !== null) {
                    $used[$actual] = true;
                }
                [$ref, $date, $total, , $product, $variable] = $p['order'];
                $rows[] = [
                    'key' => $key.'|'.$date,
                    'client' => $client['name'],
                    'title' => $this->shiftYear($variable ?? $product, (int) substr($date, 0, 4), $p['lag']),
                    'date' => $p['date'],
                    'base' => ['date' => $date, 'amount' => $total, 'ref' => $ref],
                    'yearly' => $p['yearly'],
                    'variable' => $variable !== null || ($actual !== null && $actuals[$actual][5] !== null),
                    'state' => $actual === null ? 'open' : 'arrived',
                    'on' => $actual === null ? null : $actuals[$actual][1],
                    'ticket' => null,
                    'memo' => $job['memo']['note'] ?? '',
                    'match' => $this->matchKey($client['name'], $product),
                ];
            }
            foreach ($actuals as $i => $o) {
                if (! isset($used[$i]) && $o[5] !== null) {
                    $extras[] = ['kind' => 'actual', 'client' => $client['name'], 'title' => $o[5], 'date' => $o[1], 'ticket' => null];
                }
            }
        }

        $extras = $this->applyBoard($companyId, $year, $rows, $extras);
        usort($rows, fn ($a, $b) => [$a['date'], $a['client'], $a['title']] <=> [$b['date'], $b['client'], $b['title']]);
        usort($extras, fn ($a, $b) => [$a['date'], $a['client']] <=> [$b['date'], $b['client']]);

        return ['rows' => $rows, 'extras' => $extras, 'dataUntil' => $dataUntil];
    }

    /** 前の年の受注を1年ずらす。前の年の実績がまだ無い時期は、一昨年の受注を2年ずらす */
    private function predict(array $orders, int $year, string $dataUntil): array
    {
        $found = [];
        foreach ([1, 2] as $lag) {
            $last = [];
            $kept = [];
            foreach ($orders as $order) {
                if (! str_starts_with($order[1], ($year - $lag).'-')) {
                    continue;
                }
                $date = CarbonImmutable::parse($order[1]);
                if ($lag === 2 && $date->addYearNoOverflow()->format('Y-m-d') <= $dataUntil) {
                    continue;
                }
                $expected = $date->addYearsNoOverflow($lag)->format('Y-m-d');
                $slot = $order[3];
                if (isset($last[$slot]) && $this->days($last[$slot], $order[1]) <= self::SAME_DAYS) {
                    // まとめた受注のどれかが可変なら、予定も可変にする
                    if (isset($kept[$slot])) {
                        $found[$kept[$slot]]['order'][5] ??= $order[5];
                    }
                    continue;
                }
                if ($lag === 2 && array_filter($found, fn ($f) => $f['order'][3] === $slot && $this->days($f['date'], $expected) <= self::NEAR_DAYS)) {
                    continue;
                }
                $last[$slot] = $order[1];
                $kept[$slot] = count($found);
                $before = $date->subYearNoOverflow()->format('Y-m-d');
                $found[] = [
                    'order' => $order,
                    'lag' => $lag,
                    'date' => $expected,
                    'yearly' => (bool) array_filter($orders, fn ($o) => $this->days($o[1], $before) <= self::NEAR_DAYS),
                ];
            }
        }
        usort($found, fn ($a, $b) => $a['date'] <=> $b['date']);

        return $found;
    }

    /** ボードの伝票と突き合わせる。二重登録を防ぐため、手で登録した伝票も同じ案件とみなす */
    private function applyBoard(int $companyId, int $year, array &$rows, array $extras): array
    {
        $tickets = OndemandTicket::where('company_id', $companyId)->get(['id', 'title', 'client_name', 'delivery_date', 'submission_date', 'status'])->keyBy('id');
        $marks = OndemandForecastMark::where('company_id', $companyId)->get()
            ->keyBy(fn ($m) => $m->client_hash.'|'.$m->job_hash.'|'.substr((string) $m->base_date, 0, 10));
        $dateOf = fn (OndemandTicket $t): string => ($t->delivery_date ?? $t->submission_date)?->format('Y-m-d') ?? '';

        $linked = [];
        foreach ($marks as $mark) {
            if ($mark->ticket_id && $tickets->has($mark->ticket_id)) {
                $linked[$mark->ticket_id] = true;
            }
        }
        $manual = [];
        foreach ($tickets as $ticket) {
            if (! isset($linked[$ticket->id]) && $ticket->status !== OndemandTicket::STATUS_DELETED && $dateOf($ticket) !== '') {
                $manual[$this->matchKey($ticket->client_name, $ticket->title)][] = $ticket;
            }
        }

        $consumed = [];
        foreach ($rows as &$row) {
            $mark = $marks->get($row['key']);
            $ticket = $mark?->ticket_id ? $tickets->get($mark->ticket_id) : null;
            if (! $ticket && $mark?->status !== OndemandForecastMark::SKIPPED) {
                foreach ($manual[$row['match']] ?? [] as $candidate) {
                    if (! isset($consumed[$candidate->id]) && $this->days($dateOf($candidate), $row['date']) <= self::NEAR_DAYS) {
                        $ticket = $candidate;
                        break;
                    }
                }
            }
            if ($ticket) {
                $consumed[$ticket->id] = true;
                $row['state'] = 'board';
                $row['ticket'] = $ticket->id;
                $row['on'] = $dateOf($ticket) ?: $row['on'];
                $row['variable'] = $row['variable'] || $this->isVariableTitle($ticket->title);
            } elseif ($mark?->status === OndemandForecastMark::SKIPPED && $row['state'] === 'open') {
                $row['state'] = 'skip';
            }
            unset($row['match']);
        }
        unset($row);

        foreach ($tickets as $ticket) {
            if (! isset($consumed[$ticket->id]) && $ticket->status !== OndemandTicket::STATUS_DELETED
                && $this->isVariableTitle($ticket->title) && str_starts_with($dateOf($ticket), $year.'-')) {
                $extras[] = ['kind' => 'ticket', 'client' => (string) $ticket->client_name, 'title' => $ticket->title, 'date' => $dateOf($ticket), 'ticket' => $ticket->id];
            }
        }

        return $extras;
    }

    private function isVariableTitle(string $title): bool
    {
        return str_contains($title, self::VARIABLE_WORD) && ! str_contains($title, self::SHIPPING_WORD);
    }

    private function nearest(array $actuals, string $date, array $used): ?int
    {
        $best = null;
        foreach ($actuals as $i => $o) {
            if (! isset($used[$i]) && $this->days($o[1], $date) <= self::NEAR_DAYS
                && ($best === null || $this->days($o[1], $date) < $this->days($actuals[$best][1], $date))) {
                $best = $i;
            }
        }

        return $best;
    }

    private function days(string $a, string $b): int
    {
        return (int) abs(round((strtotime($a.' UTC') - strtotime($b.' UTC')) / 86400));
    }

    private function matchKey(?string $client, ?string $title): string
    {
        return SeriesKey::client($client).'|'.SeriesKey::product($title, 'case');
    }

    /** 品名の中の年度(2026、令和8、26年度)を、ずらした年数だけ進める。全角は全角のまま */
    public function shiftYear(string $title, int $baseYear, int $lag): string
    {
        $add = function (string $digits, int $plus): string {
            $wide = preg_match('/[０-９]/u', $digits) === 1;
            $value = (string) ((int) mb_convert_kana($digits, 'n') + $plus);

            return $wide ? mb_convert_kana($value, 'N') : $value;
        };
        $title = preg_replace_callback('/(?<![0-9０-９])[2２][0０][0-9０-９]{2}(?![0-9０-９])/u', function ($m) use ($add, $baseYear, $lag) {
            return abs((int) mb_convert_kana($m[0], 'n') - $baseYear) <= 1 ? $add($m[0], $lag) : $m[0];
        }, $title);
        $title = preg_replace_callback('/(令和|(?<![A-Za-z])R)(\s*)([0-9０-９]{1,2})(?=年)/u', fn ($m) => $m[1].$m[2].$add($m[3], $lag), $title);

        return preg_replace_callback('/(?<![0-9０-９令和R])([2２][0-9０-９])(?=年度)/u', function ($m) use ($add, $baseYear, $lag) {
            return abs(2000 + (int) mb_convert_kana($m[1], 'n') - $baseYear) <= 1 ? $add($m[1], $lag) : $m[1];
        }, $title);
    }
}
