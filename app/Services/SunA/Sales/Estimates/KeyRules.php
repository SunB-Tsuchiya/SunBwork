<?php

namespace App\Services\SunA\Sales\Estimates;

use Normalizer;

// 引き当てのキーを作る決まり。Python版(見積アプリの analysis/)と同じ結果になるようにする。
//   bucket   … production_sizeclass.py(仕上がりサイズの区分)
//   classify … finishing_stats.py(加工・運賃の項目名の分類)
//   band     … finishing_qty.py(数量帯)
class KeyRules
{
    // 判の寸法(mm)
    private const STD = [
        'A' => [[841, 1189], [594, 841], [420, 594], [297, 420], [210, 297], [148, 210], [105, 148], [74, 105]],
        'B' => [[1030, 1456], [728, 1030], [515, 728], [364, 515], [257, 364], [182, 257], [128, 182], [91, 128]],
    ];

    private const BUCKETS = [
        [0, 70_000, '1:A4以下'], [70_000, 130_000, '2:B4〜A3'], [130_000, 260_000, '3:B3〜A2'],
        [260_000, 520_000, '4:B2〜A1'], [520_000, 1_000_000_000, '5:B1以上'],
    ];

    private const ZEN = ['Ａ' => 'A', 'Ｂ' => 'B', '０' => '0', '１' => '1', '２' => '2', '３' => '3', '４' => '4',
        '５' => '5', '６' => '6', '７' => '7', '８' => '8', '９' => '9', '×' => 'x', 'ｘ' => 'x'];

    private const BANDS = [
        [0, 100, '1:〜99'], [100, 500, '2:100〜499'], [500, 1000, '3:500〜999'], [1000, 3000, '4:1,000〜2,999'],
        [3000, 10000, '5:3,000〜9,999'], [10000, 1_000_000_000_000, '6:10,000以上'],
    ];

    private const PREFECTURES = ['北海道', '青森', '岩手', '宮城', '秋田', '山形', '福島', '茨城', '栃木', '群馬', '埼玉', '千葉', '東京', '神奈川', '新潟', '富山', '石川',
        '福井', '山梨', '長野', '岐阜', '静岡', '愛知', '三重', '滋賀', '京都', '大阪', '兵庫', '奈良', '和歌山', '鳥取', '島根', '岡山', '広島',
        '山口', '徳島', '香川', '愛媛', '高知', '福岡', '佐賀', '長崎', '熊本', '大分', '宮崎', '鹿児島', '沖縄'];

    private const CITIES = ['札幌' => '北海道', '仙台' => '宮城', '名古屋' => '愛知', '福岡地下鉄' => '福岡', '戸田' => '埼玉'];

    public static function area(?string $label): ?float
    {
        $s = str_replace(['X', '*'], 'x', mb_strtoupper(strtr($label ?? '', self::ZEN)));
        if (preg_match('/(\d{2,4}(?:\.\d+)?)\s*x\s*(\d{2,4}(?:\.\d+)?)/u', $s, $m)) {
            return (float) $m[1] * (float) $m[2];
        }
        if (preg_match('/\b([AB])([0-7])(?!\d)/u', $s, $m) || preg_match('/([AB])([0-7])(?!\d)/u', $s, $m)) {
            [$w, $h] = self::STD[$m[1]][(int) $m[2]];

            return (float) ($w * $h);
        }

        return null;
    }

    public static function bucket(?string $label): string
    {
        $area = self::area($label);
        if ($area !== null) {
            foreach (self::BUCKETS as [$low, $high, $name]) {
                if ($low <= $area && $area < $high) {
                    return $name;
                }
            }
        }

        return '0:判定できない';
    }

    /** 用紙の「規格 厚み」の文字から [規格, 厚み]。読めなければ両方空。paper_stats.py の parse_spec と同じ */
    public static function paperSpec(string $remark): array
    {
        $s = preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', str_replace('　', ' ', $remark));

        return preg_match('/^(\S+?)\s*判?\s+([\d.]+)\s*(\S*)$/u', $s, $m) ? [$m[1], $m[2].$m[3]] : ['', ''];
    }

    public static function band(float $quantity): ?string
    {
        foreach (self::BANDS as [$low, $high, $name]) {
            if ($low <= $quantity && $quantity < $high) {
                return $name;
            }
        }

        return null;
    }

    /** @return array{0:string,1:string,2:string} [分類, そろえた項目名, 配送先(なければ空)] */
    public static function classify(string $raw): array
    {
        $s = str_replace([' ', '　'], '', Normalizer::normalize($raw, Normalizer::FORM_KC));
        $s = preg_replace('/^[\d,]+(部|セット|枚|冊|本|個|か所|ヵ所|ケ所)(?=\D)/u', '', $s); // 『500部クラフト包装』→『クラフト包装』
        $s = preg_replace('/^適量/u', '', $s);
        foreach (self::PREFECTURES as $p) { // 配送先(県名で始まる)
            if (str_starts_with($s, $p) && (preg_match('/^'.$p.'(都|道|府|県)?([^\x{3040}-\x{30ff}]{0,6})$/u', $s)
                || str_starts_with($s, $p.'県') || str_starts_with($s, $p.'都'))) {
                return ['運賃・配送', "配送($p)", $p];
            }
        }
        foreach (self::CITIES as $city => $p) {
            if (str_starts_with($s, $city) && mb_strlen($s) <= mb_strlen($city) + 4) {
                return ['運賃・配送', "配送($p)", $p];
            }
        }
        $has = fn (string $pattern): bool => preg_match('/'.$pattern.'/u', $s) === 1;
        if ($has('(中国|四国|関東|中部|東北|九州|近畿|関西|東海|北陸|北海道・九州|全国)') && ! $has('断裁|折|型')) {
            return ['運賃・配送', "配送($s)", $s];
        }
        if ($has('宅急便|バイク便|発送|納品|配送|運賃|送料|便|直送')) {
            return ['運賃・配送', $s, ''];
        }
        if ($has('梱包|包装|クラフト|ダンボール|段ボール|ケース')) {
            return ['梱包・包装', $s, ''];
        }
        if ($has('^(型抜き?|抜き?型|抜|型|型抜|抜型)$') || $has('型代|型抜|抜型|抜き型')) {
            return ['型抜き', str_contains($s, '型代') ? '型代' : '型抜き', ''];
        }
        if ($has('合紙')) {
            return ['合紙', $s, ''];
        }
        if ($has('折')) {
            return ['折り', preg_match('/(巻|Z|観音|DM)?\d折/u', $s, $m) ? $m[0] : '折り', ''];
        }
        if ($has('断裁|大断ち|三方')) {
            return ['断裁', $s, ''];
        }
        if ($has('綴|丁合|製本|アジロ|無線|中綴')) {
            return ['製本・丁合', preg_match('/\d種丁合/u', $s, $m) ? $m[0] : $s, ''];
        }
        if ($has('PP|ニス|UV|箔|エンボス|ラミ|コーティング')) {
            return ['表面加工', $s, ''];
        }
        if ($has('製袋|袋|ポケット|貼')) {
            return ['袋・貼り加工', $s, ''];
        }

        return ['その他', $s, ''];
    }
}
