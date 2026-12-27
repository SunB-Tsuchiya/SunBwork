<?php

namespace App\Services\SunA\Sales\Estimates;

use InvalidArgumentException;
use Normalizer;

// 用紙の値上げの反映。Python版 estimator/price_hike.py と同じ。
// 登録: ['date' => 実施日, 'rate' => 率(%), 'brand' => 銘柄に含まれる言葉(空なら全部)]
// 実績の日付が実施日より前の単価にだけ掛ける。まだ始まっていない値上げは掛けない。複数は掛け合わせる。
class PriceHike
{
    /** 画面から来た登録を検査して、実施日順にそろえる。誤りは InvalidArgumentException */
    public static function clean(mixed $items): array
    {
        if (! is_array($items) || ! array_is_list($items) || count($items) > 200) {
            throw new InvalidArgumentException('値上げの登録が多すぎるか、形が違います');
        }
        $out = [];
        foreach ($items as $x) {
            $day = is_array($x) ? (string) ($x['date'] ?? '') : '';
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new InvalidArgumentException('実施日を入れてください');
            }
            $rate = is_numeric($x['rate'] ?? null) ? (float) $x['rate'] : 0.0;
            if ($rate < -50 || $rate > 100 || $rate == 0.0) {
                throw new InvalidArgumentException('率は -50〜100 の範囲で、0以外を入れてください');
            }
            $text = fn (string $key, int $limit): string => mb_substr(trim((string) ($x[$key] ?? '')), 0, $limit);
            $out[] = ['date' => $day, 'rate' => $rate, 'brand' => $text('brand', 60), 'memo' => $text('memo', 100)];
        }
        usort($out, fn (array $a, array $b) => strcmp($a['date'], $b['date']) ?: strcmp($a['brand'], $b['brand']));

        return $out;
    }

    public static function applied(array $hikes, string $brand, string $recorded, string $asOf): array
    {
        $name = self::plain($brand);

        return array_values(array_filter($hikes, fn (array $h): bool => strcmp($recorded, $h['date']) < 0
            && strcmp($h['date'], $asOf) < 0
            && str_contains($name, self::plain($h['brand'] ?? ''))));
    }

    public static function factor(array $hikes, string $brand, string $recorded, string $asOf): float
    {
        $factor = 1.0;
        foreach (self::applied($hikes, $brand, $recorded, $asOf) as $hike) {
            $factor *= 1 + $hike['rate'] / 100;
        }

        return $factor;
    }

    private static function plain(string $text): string
    {
        return preg_replace('/[\p{Z}\s]+/u', '', mb_strtolower(Normalizer::normalize($text, Normalizer::FORM_KC)));
    }
}
