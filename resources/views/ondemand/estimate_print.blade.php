<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<title>御見積書 {{ $estimate->client_name }} {{ $estimate->product_name }}</title>
<style>
    @page { size: A4 portrait; margin: 10mm; }
    body { font-family: "Yu Mincho", "MS Mincho", serif; font-size: 10pt; color: #000; width: 190mm; margin: 0 auto; }
    h1 { text-align: center; font-size: 20pt; letter-spacing: .6em; margin: 4mm 0; }
    .date { text-align: right; }
    .top { display: flex; justify-content: space-between; align-items: flex-start; margin: 4mm 0; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #000; padding: 1mm 1.5mm; vertical-align: top; }
    th { font-weight: normal; }
    .head { width: 115mm; }
    .head th { width: 18mm; }
    .company { width: 68mm; text-align: center; }
    .num { text-align: right; white-space: nowrap; }
    .sum { width: 80mm; margin-left: auto; }
    .sum th { width: 30mm; }
    .memo { border: 1px solid #000; padding: 2mm; min-height: 20mm; white-space: pre-wrap; margin-top: 3mm; }
    .noprint { margin: 3mm 0; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
    @media print { .noprint { display: none; } }
</style>
</head>
<body>
    <div class="noprint">
        <button type="button" onclick="window.print()">印刷 / PDFに保存</button>
    </div>

    <h1>御見積書</h1>
    <div class="date">{{ $estimate->estimate_date?->format('Y年n月j日') }}</div>

    <div class="top">
        <table class="head">
            <tr><th>得意先</th><td>{{ $estimate->client_name }} 様</td></tr>
            <tr><th>品名</th><td>{{ $estimate->product_name }}</td></tr>
            <tr><th>部数</th><td>{{ $estimate->copies === null ? '' : number_format($estimate->copies).' 部' }}</td></tr>
            <tr><th>税込金額</th><td>{{ number_format($estimate->total + $estimate->tax) }} 円</td></tr>
        </table>
        <div class="company">
            <b>{{ $company?->name }}</b>
            <div>担当: {{ $estimate->person }}</div>
        </div>
    </div>

    <table>
        <thead>
            <tr><th>内容</th><th>判型</th><th>色数</th><th>数量</th><th>単価</th><th>金額</th><th>備考</th></tr>
        </thead>
        <tbody>
            @foreach ($estimate->lines as $line)
                <tr>
                    <td>{{ trim($line->part_name.' '.$line->category.' '.$line->item_name) }}</td>
                    <td>{{ $line->format_size }}</td>
                    <td class="num">{{ $line->color_count === null ? '' : (float) $line->color_count }}</td>
                    <td class="num">{{ $line->quantity === null ? '' : number_format($line->quantity, floor($line->quantity) == $line->quantity ? 0 : 2) }}</td>
                    <td class="num">{{ $line->unit_price === null ? '' : number_format($line->unit_price, floor($line->unit_price) == $line->unit_price ? 0 : 2) }}</td>
                    <td class="num">{{ number_format($line->amount) }}</td>
                    <td>{{ $line->note }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="sum" style="margin-top:3mm">
        <tr><th>小計</th><td class="num">{{ number_format($estimate->subtotal) }}</td></tr>
        @if ($estimate->adjustment)
            <tr><th>調整</th><td class="num">{{ number_format($estimate->adjustment) }}</td></tr>
        @endif
        <tr><th>合計</th><td class="num">{{ number_format($estimate->total) }}</td></tr>
        <tr><th>消費税 {{ $taxRate }}%</th><td class="num">{{ number_format($estimate->tax) }}</td></tr>
        <tr><th>税込価格</th><td class="num">{{ number_format($estimate->total + $estimate->tax) }}</td></tr>
    </table>

    @if ($estimate->memo)
        <div class="memo">{{ $estimate->memo }}</div>
    @endif
</body>
</html>
