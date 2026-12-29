<?php

namespace App\Services\SalesAnalysis;

use App\Services\SalesAnalysis\Exceptions\SalesWorkbookException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * 独自受注の B（`SB独自_2026.xlsx`。1行目が見出し・1行1受注）を読む（SBDIRECT_PLAN1.md）。
 * 計算式は評価しない。「営業担当」は分析に使わない個人情報なので読み込まない。
 */
class SalesDirectLedgerReader
{
    /** 列 => [内部キー, 見出し] */
    private const COLUMNS = [
        'B' => ['order_number', '受注No.'],
        'C' => ['client_name', '得意先'],
        'D' => ['product_name', '品名'],
        'G' => ['processing_type', '加工形式'],
        'H' => ['manufacturing_type', '製造区分'],
        'I' => ['quantity', '数量'],
        'K' => ['order_amount', '受注額'],
        'L' => ['ordered_on', '受注日'],
        'O' => ['shipped_on', '出荷日'],
    ];

    /**
     * @return array{errors: array<int, string>, rows: array<int, array<string, mixed>>}
     *
     * @throws SalesWorkbookException
     */
    public function read(string $path): array
    {
        try {
            $spreadsheet = IOFactory::load($path);
        } catch (Throwable) {
            throw new SalesWorkbookException('xlsxファイルを読み込めませんでした。');
        }

        if ($spreadsheet->getSheetCount() !== 1) {
            throw new SalesWorkbookException('対象シートが1つではありません。余分なシートを削除してください。');
        }

        $sheet = $spreadsheet->getActiveSheet();
        $errors = [];
        foreach (self::COLUMNS as $col => [, $label]) {
            $actual = trim((string) $sheet->getCell("{$col}1")->getValue());
            if ($actual !== $label) {
                $errors[] = "見出し不一致: {$col}列 期待値「{$label}」実際「{$actual}」";
            }
        }
        if ($errors !== []) {
            return ['errors' => $errors, 'rows' => []];
        }

        $rows = [];
        $highest = $sheet->getHighestDataRow();
        for ($r = 2; $r <= $highest; $r++) {
            $raw = [];
            foreach (self::COLUMNS as $col => [$key]) {
                $raw[$key] = $sheet->getCell("{$col}{$r}")->getValue();
            }
            if (collect($raw)->every(fn ($v) => $v === null || trim((string) $v) === '')) {
                continue;
            }

            $row = [
                'order_number' => $this->text($raw['order_number']),
                'client_name' => $this->text($raw['client_name']),
                'product_name' => $this->text($raw['product_name']),
                'processing_type' => $this->text($raw['processing_type']),
                'manufacturing_type' => $this->text($raw['manufacturing_type']),
                'quantity' => $this->number($raw['quantity']),
                'order_amount' => $this->number($raw['order_amount']),
                'ordered_on' => $this->date($raw['ordered_on']),
                'shipped_on' => $this->date($raw['shipped_on']),
            ];

            foreach (['order_number' => '受注No.', 'order_amount' => '受注額', 'shipped_on' => '出荷日'] as $key => $label) {
                if ($row[$key] === null) {
                    $errors[] = "{$r}行目: {$label}が読み取れません。";
                }
            }
            $rows[] = $row;
        }

        if ($rows === []) {
            throw new SalesWorkbookException('受注データが1件もありません。');
        }

        return ['errors' => $errors, 'rows' => $rows];
    }

    private function text($value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function number($value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $text = str_replace([',', '，', ' ', '　'], '', mb_convert_kana((string) $value, 'n'));

        return is_numeric($text) ? (float) $text : null;
    }

    /** 'yy/mm/dd'・'yyyy/mm/dd'・Excelの日付値を、日付だけの文字列にする（UTC変換を通さない） */
    private function date($value): ?string
    {
        if (is_int($value) || is_float($value)) {
            try {
                return ExcelDate::excelToDateTimeObject($value)->format('Y-m-d');
            } catch (Throwable) {
                return null;
            }
        }
        if (! preg_match('/^(\d{2}|\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', mb_convert_kana(trim((string) $value), 'n'), $m)) {
            return null;
        }
        $year = strlen($m[1]) === 2 ? 2000 + (int) $m[1] : (int) $m[1];

        return checkdate((int) $m[2], (int) $m[3], $year) ? sprintf('%04d-%02d-%02d', $year, $m[2], $m[3]) : null;
    }
}
