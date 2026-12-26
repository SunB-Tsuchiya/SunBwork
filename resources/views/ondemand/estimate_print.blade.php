<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<title>御見積書 {{ $estimate->client_name }} {{ $estimate->product_name }}</title>
<style>
    @page { size: A4 portrait; margin: 10mm; }
    body { font-family: "ＭＳ Ｐゴシック", "MS PGothic", sans-serif; font-size: 10pt; color: #000; width: 188mm; margin: 0 auto; }
    .date { text-align: right; }
    h1 { text-align: center; font-size: 20pt; font-weight: normal; margin: 2mm 0 5mm; }
    .rough { font-size: 12pt; }
    .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 5mm; }
    .left { width: 105mm; }
    .addressee { font-size: 14pt; font-weight: bold; border-bottom: 1px solid #000; padding-bottom: 1mm; }
    .company { text-align: right; line-height: 1.7; font-size: 9.5pt; }
    .company .name { font-size: 11pt; }
    table { border-collapse: collapse; width: 100%; table-layout: fixed; }
    th, td { border: 1px solid #000; padding: .6mm 1.5mm; overflow-wrap: anywhere; vertical-align: middle; }
    th { font-weight: normal; }
    .spec th { width: 16mm; }
    .amount { margin-top: 6mm; border: 2px solid #000; padding: 2mm 3mm; display: flex; justify-content: space-between; align-items: center; }
    .amount b { font-size: 17pt; }
    .lines { margin-top: 4mm; }
    .lines .section { text-align: center; }
    .num { text-align: right; white-space: nowrap; }
    thead { display: table-header-group; }
    tbody { break-inside: avoid; }
    .foot { display: flex; justify-content: space-between; align-items: flex-start; gap: 5mm; margin-top: 3mm; break-inside: avoid; }
    .memo { flex: 1; border: 1px solid #000; min-height: 26mm; padding: 1mm 2mm; white-space: pre-wrap; }
    .totals { width: 70mm; }
    .bottom { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 3mm; break-inside: avoid; }
    .stamps { width: 60mm; }
    .stamps th { font-size: 9pt; text-align: center; }
    .stamps td { height: 16mm; }
    .noprint { margin: 3mm 0; }
    @media print { .noprint { display: none; } }
</style>
</head>
<body>
    <div class="noprint">
        <button type="button" onclick="window.print()">印刷 / PDFに保存</button>
    </div>

    <div class="date">発行日：{{ $date }}</div>
    <h1>御　見　積　書 @if ($estimate->rough)<span class="rough">（概算）</span>@endif</h1>

    <div class="top">
        <div class="left">
            <div class="addressee">{{ $addressee }}</div>
            <p>下記の通り、お見積もりいたします。</p>
            <table class="spec">
                <tr><th>案件</th><td colspan="3">{{ $estimate->product_name }}</td></tr>
                <tr><th>部数</th><td colspan="3">{{ $estimate->copies === null ? '' : number_format($estimate->copies).' 部' }}</td></tr>
                <tr><th>判型</th><td>{{ $estimate->size_label }}</td><th>色数</th><td>{{ $estimate->color_label }}</td></tr>
            </table>
        </div>
        <div>
            <div class="company">
                <div class="name">{{ $company }}</div>
                <div>{{ $address }}</div>
                <div>{{ $tel }}</div>
                <div>担当：{{ $estimate->person }}</div>
            </div>
            <div class="amount"><span>御見積金額（税込）</span><b>¥{{ number_format($estimate->total + $estimate->tax) }}</b></div>
        </div>
    </div>

    <table class="lines">
        <colgroup><col style="width:9%"><col style="width:33%"><col style="width:14%"><col style="width:8%"><col style="width:10%"><col style="width:12%"><col style="width:14%"></colgroup>
        <thead>
            <tr><th>区分</th><th>項目</th><th>仕様</th><th>数量</th><th>単価</th><th>金額</th><th>備考</th></tr>
        </thead>
        @foreach ($sections as $section)
            <tbody>
                @foreach ($section['rows'] as $i => $row)
                    <tr>
                        @if ($i === 0)<td class="section" rowspan="{{ count($section['rows']) + 1 }}">{{ $section['name'] }}</td>@endif
                        <td>{{ $row['label'] }}{{ $row['tax_free'] ? '（非課税）' : '' }}</td>
                        <td>{{ $row['spec'] }}</td>
                        <td class="num">{{ $row['quantity'] === null ? '' : number_format($row['quantity'], floor($row['quantity']) == $row['quantity'] ? 0 : 2) }}</td>
                        <td class="num">{{ $row['unit_price'] === null ? '' : number_format($row['unit_price'], floor($row['unit_price']) == $row['unit_price'] ? 0 : 2) }}</td>
                        <td class="num">{{ number_format($row['amount']) }}</td>
                        <td>{{ $row['note'] }}</td>
                    </tr>
                @endforeach
                <tr><td colspan="3"></td><td>小　計</td><td class="num">{{ number_format($section['subtotal']) }}</td><td></td></tr>
            </tbody>
        @endforeach
    </table>

    <div class="foot">
        <div class="memo">備考
{{ $estimate->memo }}</div>
        <table class="totals">
            <tr><th>小計</th><td class="num">¥{{ number_format($estimate->subtotal) }}</td></tr>
            <tr><th>調整</th><td class="num">¥{{ number_format($estimate->adjustment) }}</td></tr>
            <tr><th>うち非課税</th><td class="num">¥{{ number_format($taxFree) }}</td></tr>
            <tr><th>消費税{{ $taxRate }}％</th><td class="num">¥{{ number_format($estimate->tax) }}</td></tr>
            <tr><th>合計（税込）</th><td class="num">¥{{ number_format($estimate->total + $estimate->tax) }}</td></tr>
        </table>
    </div>

    <div class="bottom">
        <table class="stamps">
            <tr><th>担当者</th><th>上長</th><th>部門長</th></tr>
            <tr><td></td><td></td><td></td></tr>
        </table>
        <div>見積期限：発行日より1カ月</div>
    </div>
</body>
</html>
