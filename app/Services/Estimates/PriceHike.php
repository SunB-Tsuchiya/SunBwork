<?php

namespace App\Services\Estimates;

use Normalizer;

// 用紙の値上げの反映。Python版 estimator/price_hike.py と同じ。
// 登録: ['date' => 実施日, 'rate' => 率(%), 'brand' => 銘柄に含まれる言葉(空なら全部)]
// 実績の日付が実施日より前の単価にだけ掛ける。まだ始まっていない値上げは掛けない。複数は掛け合わせる。
class PriceHike
{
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
