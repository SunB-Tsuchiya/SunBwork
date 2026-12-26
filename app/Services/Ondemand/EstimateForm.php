<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandEstimate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * 見積書の内容を組み立てる。
 * 区分ごとの欄と小計（サンエー版）に、宛名・会社情報・非課税・押印欄（サン・ブレーンの様式）を合わせた体裁。
 */
class EstimateForm
{
    public const COMPANY = '株式会社サン・ブレーン';

    public const ADDRESS = '〒114-0014　東京都北区田端6-1-1田端ASUKAタワー17階';

    public const TEL = 'Tel: 03-3823-3164　Fax: 03-3823-3165';

    public const NO_CATEGORY = 'その他';

    private const MONEY = '"¥"#,##0;[Red]"¥"\-#,##0';

    /** 区分ごとの明細。並びは保存した順 */
    public function sections(OndemandEstimate $estimate): array
    {
        return $estimate->lines
            ->groupBy(fn ($line) => filled($line->category) ? $line->category : self::NO_CATEGORY)
            ->map(fn ($lines, $name) => [
                'name' => (string) $name,
                'rows' => $lines->map(fn ($line) => [
                    'label' => $line->displayLabel(),
                    'spec' => $line->spec(),
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'amount' => (int) $line->amount,
                    // 金額を手で入れた行は、数量×単価の式にしない
                    'fixed' => $line->amount_override !== null,
                    'note' => (string) $line->note,
                    'tax_free' => (bool) $line->tax_free,
                ])->values()->all(),
                'subtotal' => (int) $lines->sum('amount'),
            ])->values()->all();
    }

    public function taxFree(OndemandEstimate $estimate): int
    {
        return (int) $estimate->lines->filter(fn ($line) => $line->tax_free)->sum('amount');
    }

    public function addressee(OndemandEstimate $estimate): string
    {
        $client = trim((string) $estimate->client_name);
        $contact = trim((string) $estimate->contact);

        return $contact === '' ? "{$client}　御中" : "{$client}　{$contact}様";
    }

    public function date(OndemandEstimate $estimate): string
    {
        $date = $estimate->estimate_date;

        return $date ? '令和'.($date->year - 2018).'年'.$date->month.'月'.$date->day.'日' : '';
    }

    public function spreadsheet(OndemandEstimate $estimate): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getDefaultStyle()->getFont()->setName('ＭＳ Ｐゴシック')->setSize(10);
        $sheet = $book->getActiveSheet()->setTitle('見積書');
        foreach (['A' => 10, 'B' => 36, 'C' => 14, 'D' => 9, 'E' => 11, 'F' => 14, 'G' => 20] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $text = fn (string $cell, ?string $value) => $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
        $merge = function (string $range, ?string $value = null) use ($sheet, $text) {
            $sheet->mergeCells($range);
            if ($value !== null) {
                $text(explode(':', $range)[0], $value);
            }
        };
        $box = fn (string $range) => $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $align = fn (string $range, string $horizontal) => $sheet->getStyle($range)->getAlignment()->setHorizontal($horizontal);

        $merge('E1:G1', '発行日：'.$this->date($estimate));
        $align('E1', Alignment::HORIZONTAL_RIGHT);
        $merge('A2:G2', $estimate->rough ? '御　見　積　書（概算）' : '御　見　積　書');
        $align('A2', Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A2')->getFont()->setSize(20);
        $sheet->getRowDimension(2)->setRowHeight(30);

        $merge('A4:C4', $this->addressee($estimate));
        $sheet->getStyle('A4')->getFont()->setSize(14)->setBold(true);
        $merge('A5:C5', '下記の通り、お見積もりいたします。');
        foreach ([4 => self::COMPANY, 5 => self::ADDRESS, 6 => self::TEL, 7 => '担当：'.$estimate->person] as $row => $value) {
            $merge("D{$row}:G{$row}", $value);
            $align("D{$row}", Alignment::HORIZONTAL_RIGHT);
        }

        $spec = ['案件' => (string) $estimate->product_name,
            '部数' => $estimate->copies === null ? '' : number_format($estimate->copies).'部',
            '判型' => (string) $estimate->size_label, '色数' => (string) $estimate->color_label];
        $row = 9;
        foreach ($spec as $label => $value) {
            $text("A{$row}", $label);
            $merge("B{$row}:C{$row}", $value);
            $row++;
        }
        $box('A9:C12');

        $merge('E11:E12', '御見積金額（税込）');
        $sheet->getStyle('E11')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $merge('F11:G12');
        $sheet->getStyle('F11')->getFont()->setSize(16)->setBold(true);
        $sheet->getStyle('F11')->getNumberFormat()->setFormatCode(self::MONEY);
        $sheet->getStyle('F11')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $box('E11:G12');

        $head = 14;
        foreach (['区分', '項目', '仕様', '数量', '単価', '金額', '備考'] as $i => $label) {
            $text(chr(65 + $i).$head, $label);
        }
        $align("A{$head}:G{$head}", Alignment::HORIZONTAL_CENTER);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($head, $head);

        $row = $head + 1;
        $subtotals = [];
        foreach ($this->sections($estimate) as $section) {
            $first = $row;
            foreach ($section['rows'] as $line) {
                $text("B{$row}", $line['label'].($line['tax_free'] ? '（非課税）' : ''));
                $text("C{$row}", $line['spec']);
                if ($line['quantity'] !== null) {
                    $sheet->setCellValue("D{$row}", (float) $line['quantity']);
                }
                if ($line['unit_price'] !== null) {
                    $sheet->setCellValue("E{$row}", (float) $line['unit_price']);
                    $decimal = floor($line['unit_price']) != $line['unit_price'];
                    $sheet->getStyle("E{$row}")->getNumberFormat()->setFormatCode($decimal ? '"¥"#,##0.00' : self::MONEY);
                }
                $sheet->setCellValue("F{$row}", $line['fixed'] ? $line['amount'] : "=ROUND(D{$row}*E{$row},0)");
                $text("G{$row}", $line['note']);
                $row++;
            }
            $text("E{$row}", '小　計');
            $sheet->setCellValue("F{$row}", '=SUM(F'.$first.':F'.($row - 1).')');
            $subtotals[] = "F{$row}";
            $merge("A{$first}:A{$row}", $section['name']);
            $sheet->getStyle("A{$first}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER)->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $row++;
        }
        $end = $row - 1;
        $box("A{$head}:G{$end}");
        $sheet->getStyle('B'.($head + 1).":C{$end}")->getAlignment()->setShrinkToFit(true);
        $sheet->getStyle('F'.($head + 1).":F{$end}")->getNumberFormat()->setFormatCode(self::MONEY);

        $row++;
        $top = $row;
        [$sum, $adjust, $free, $tax, $total] = [$top, $top + 1, $top + 2, $top + 3, $top + 4];
        foreach ([$sum => '小計', $adjust => '調整', $free => 'うち非課税', $tax => '消費税10％', $total => '合計（税込）'] as $r => $label) {
            $text("E{$r}", $label);
        }
        $sheet->setCellValue("F{$sum}", $subtotals === [] ? 0 : '='.implode('+', $subtotals));
        $sheet->setCellValue("F{$adjust}", (int) $estimate->adjustment);
        $sheet->setCellValue("F{$free}", $this->taxFree($estimate));
        $sheet->setCellValue("F{$tax}", "=ROUND(MAX(0,F{$sum}+F{$adjust}-F{$free})*0.1,0)");
        $sheet->setCellValue("F{$total}", "=F{$sum}+F{$adjust}+F{$tax}");
        $sheet->setCellValue('F11', "=F{$total}");
        $sheet->getStyle("F{$sum}:F{$total}")->getNumberFormat()->setFormatCode(self::MONEY);
        $box("E{$sum}:F{$total}");

        // 備考（お客様向け）
        $text("A{$top}", '備考');
        $merge('A'.($top + 1).':C'.$total, (string) $estimate->memo);
        $sheet->getStyle('A'.($top + 1))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $box('A'.($top + 1).':C'.$total);

        $stamp = $total + 2;
        $text("A{$stamp}", '担当者');
        $text("B{$stamp}", '上長');
        $text("C{$stamp}", '部門長');
        $align("A{$stamp}:C{$stamp}", Alignment::HORIZONTAL_CENTER);
        $box("A{$stamp}:C".($stamp + 1));
        $sheet->getRowDimension($stamp + 1)->setRowHeight(48);
        $merge('E'.($stamp + 1).':G'.($stamp + 1), '見積期限：発行日より1カ月');
        $sheet->getStyle('E'.($stamp + 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_BOTTOM);

        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToPage(true)->setFitToWidth(1)->setFitToHeight(0)->setPrintArea('A1:G'.($stamp + 1));
        $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);

        return $book;
    }
}
