<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandEstimate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/** SB の見積書の様式に合わせて、見積書の内容を組み立てる */
class EstimateForm
{
    public const ADDRESS = '〒114-0014　東京都北区田端6-1-1田端ASUKAタワー17階';

    public const TEL = 'Tel: 03-3823-3164　Fax: 03-3823-3165';

    /** 様式の明細欄は 20～44 行目 */
    private const FIRST_ROW = 20;

    private const TEMPLATE_ROWS = 25;

    /** 見積書に出す行。調整があれば、最後に1行足す */
    public function rows(OndemandEstimate $estimate): array
    {
        $rows = $estimate->lines->map(fn ($line) => [
            'label' => $line->displayLabel(),
            'quantity' => $line->quantity,
            'unit_price' => $line->unit_price,
            'amount' => (int) $line->amount,
            // 金額を手で入れた行は、数量×単価の式にしない
            'fixed' => $line->amount_override !== null,
            'note' => (string) $line->note,
            'tax_free' => (bool) $line->tax_free,
        ])->all();

        if ((int) $estimate->adjustment !== 0) {
            $rows[] = [
                'label' => (int) $estimate->adjustment < 0 ? '値引き' : '調整', 'quantity' => null, 'unit_price' => null,
                'amount' => (int) $estimate->adjustment, 'fixed' => true, 'note' => '', 'tax_free' => false,
            ];
        }

        return $rows;
    }

    public function addressee(OndemandEstimate $estimate): string
    {
        $client = trim((string) $estimate->client_name);
        $contact = trim((string) $estimate->contact);

        return $contact === '' ? "{$client}　御中" : "{$client}　{$contact}様";
    }

    public function subject(OndemandEstimate $estimate): string
    {
        $copies = $estimate->copies ? '（'.number_format($estimate->copies).'部）' : '';

        return '案件　'.$estimate->product_name.$copies;
    }

    public function spreadsheet(OndemandEstimate $estimate): Spreadsheet
    {
        $book = IOFactory::load(resource_path('ondemand/estimate_template.xlsx'));
        $sheet = $book->getSheet(0);
        $rows = $this->rows($estimate);

        // 25行を超える分は、明細欄の中に行を足す（下の小計などは下へずれる）
        $extra = max(0, count($rows) - self::TEMPLATE_ROWS);
        if ($extra > 0) {
            $last = self::FIRST_ROW + self::TEMPLATE_ROWS - 1;
            $sheet->insertNewRowBefore($last, $extra);
            for ($r = $last; $r < $last + $extra; $r++) {
                $sheet->duplicateStyle($sheet->getStyle('A'.($last - 1).':I'.($last - 1)), "A{$r}:I{$r}");
                $sheet->mergeCells("A{$r}:D{$r}");
                $sheet->mergeCells("H{$r}:I{$r}");
                $sheet->getRowDimension($r)->setRowHeight($sheet->getRowDimension($last - 1)->getRowHeight());
            }
            $sheet->getPageSetup()->setPrintArea('A1:I'.(50 + $extra));
        }

        $text = fn (string $cell, string $value) => $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);

        if ($estimate->estimate_date) {
            $sheet->setCellValue('I1', Date::PHPToExcel($estimate->estimate_date->format('Y-m-d')));
        }
        $text('A11', $this->addressee($estimate));
        $text('A13', $this->subject($estimate));
        $text('I16', '担当：'.$estimate->person);

        foreach ($rows as $i => $row) {
            $r = self::FIRST_ROW + $i;
            $text("A{$r}", $row['label']);
            if ($row['quantity'] !== null) {
                $sheet->setCellValue("E{$r}", (float) $row['quantity']);
            }
            if ($row['unit_price'] !== null) {
                $sheet->setCellValue("F{$r}", (float) $row['unit_price']);
                if (floor($row['unit_price']) != $row['unit_price']) {
                    $sheet->getStyle("F{$r}")->getNumberFormat()->setFormatCode('"¥"#,##0.00');
                }
            }
            $sheet->setCellValue("G{$r}", $row['fixed'] ? $row['amount'] : "=ROUND(E{$r}*F{$r},0)");
            $text("H{$r}", $row['note']);
        }

        $end = self::FIRST_ROW + self::TEMPLATE_ROWS - 1 + $extra;
        [$sub, $tax, $free, $total] = [$end + 1, $end + 2, $end + 3, $end + 4];
        $sheet->setCellValue("H{$free}", array_sum(array_map(fn ($row) => $row['tax_free'] ? $row['amount'] : 0, $rows)));
        $sheet->setCellValue("H{$sub}", '=SUM(G'.self::FIRST_ROW.":G{$end})-H{$free}");
        $sheet->setCellValue("H{$tax}", "=ROUND(H{$sub}*0.1,0)");
        $sheet->setCellValue("H{$total}", "=SUM(H{$sub}:H{$free})");

        return $book;
    }
}
