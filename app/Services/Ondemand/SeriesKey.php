<?php

namespace App\Services\Ondemand;

use App\Services\SalesAnalysis\ClientNameNormalizer;
use App\Services\SalesAnalysis\ProductNameNormalizer;

/** 品名から「同じ案件の繰り返し」を見つけるためのキーを作る */
class SeriesKey
{
    public const LEVELS = [
        'exact' => '名前がそのまま同じ',
        'year' => '年を除くと同じ',
        'case' => '年・季節・月・回数の表記を除くと同じ',
        'series' => '数字もすべて除くと同じ',
    ];

    /** 季節・学期・月・回数の表記。案件名から除き、「時期」として別に持つ */
    private const SLOT = '/(春|夏|秋|冬)(季|期)?|前期|後期|中期|上期|下期|直前|[1-9]学期|(VOL|NO)\.?\s*\d+|第\s*\d+\s*(回|号|版|弾|期)|\d+\s*(回目|回|号|月号|月度|月)(分)?/u';

    /** 品名の中の時期の表記（春季、第2回など）。なければ空文字 */
    public static function slot(?string $name): string
    {
        preg_match_all(self::SLOT, mb_strtoupper(mb_convert_kana((string) $name, 'KVas')), $m);

        return implode(' ', $m[0]);
    }

    public static function client(?string $name): string
    {
        return ClientNameNormalizer::normalize((string) $name);
    }

    public static function product(?string $name, string $level): string
    {
        $text = mb_strtoupper(mb_convert_kana(trim((string) $name), 'KVas'));

        if ($level !== 'exact') {
            $text = preg_replace('/(令和|平成|(?<![A-Z])[RH])\s*(\d{1,2}|元)\s*(年度版|年度用|年度|年)/u', '', $text);
            $text = ProductNameNormalizer::normalize($text);
        }
        if ($level === 'case') {
            $text = preg_replace(self::SLOT, '', $text);
        }
        if ($level === 'series') {
            $text = preg_replace('/(春|夏|秋|冬)(季|期)?|前期|後期|中期|上期|下期|直前|[1-9]学期/u', '', $text);
            $text = preg_replace('/(VOL|NO)\.?\s*\d+|第?\s*\d+\s*(回|号|月号|月|版|弾|期)(分|目)?/u', '', $text);
            $text = preg_replace('/\d+/u', '', $text);
        }

        return preg_replace('/[\s\-_・,.()\[\]【】「」『』〈〉<>\/#~〜]+/u', '', $text);
    }
}
