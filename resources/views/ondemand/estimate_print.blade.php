<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<title>御見積書 {{ $estimate->client_name }} {{ $estimate->product_name }}</title>
<style>
    @page { size: A4 portrait; margin: 10mm; }
    body { font-family: "ＭＳ Ｐゴシック", "MS PGothic", sans-serif; font-size: 10pt; color: #000; width: 180mm; margin: 0 auto; }
    .date { text-align: right; font-size: 11pt; }
    h1 { text-align: center; font-size: 20pt; font-weight: normal; margin: 3mm 0 6mm; }
    .addressee { font-size: 14pt; font-weight: bold; }
    .subject { font-size: 9pt; font-weight: bold; border-bottom: 1px solid #000; margin-top: 3mm; padding-bottom: 1mm; }
    .intro { display: flex; justify-content: space-between; margin: 1mm 0 4mm; }
    .company { text-align: right; line-height: 1.7; }
    .company .name { font-size: 11pt; }
    table { border-collapse: collapse; width: 100%; table-layout: fixed; }
    th, td { border: 1px solid #000; padding: 0 1.5mm; height: 5.6mm; overflow-wrap: anywhere; }
    th { font-weight: normal; font-size: 11pt; }
    .num { text-align: right; white-space: nowrap; }
    .totals td { font-size: 11pt; text-align: center; height: 6.5mm; }
    .totals .blank { border: none; }
    .bottom { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 2mm; }
    .stamps { width: 60mm; }
    .stamps th { font-size: 9pt; }
    .stamps td { height: 18mm; }
    .limit { font-size: 11pt; }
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

    <div class="date">発行日：　{{ $date }}</div>
    <h1>御　見　積　書</h1>
    <div class="addressee">{{ $addressee }}</div>
    <div class="subject">{{ $subject }}</div>

    <div class="intro">
        <div style="padding-top: 8mm">下記の通り、お見積もりさせていただきます。<br>ご検討のほど、よろしくお願いいたします。</div>
        <div class="company">
            <div class="name">株式会社サン・ブレーン</div>
            <div>{{ $address }}</div>
            <div>{{ $tel }}</div>
            <div>担当：{{ $estimate->person }}</div>
        </div>
    </div>

    <table>
        <colgroup><col style="width:42%"><col style="width:9%"><col style="width:12%"><col style="width:14%"><col style="width:23%"></colgroup>
        <thead>
            <tr><th>項目</th><th>数　量</th><th>単　価</th><th>金　額</th><th>備　考</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['label'] }}{{ $row['tax_free'] ? '（非課税）' : '' }}</td>
                    <td class="num">{{ $row['quantity'] === null ? '' : number_format($row['quantity'], floor($row['quantity']) == $row['quantity'] ? 0 : 2) }}</td>
                    <td class="num">{{ $row['unit_price'] === null ? '' : '¥'.number_format($row['unit_price'], floor($row['unit_price']) == $row['unit_price'] ? 0 : 2) }}</td>
                    <td class="num">¥{{ number_format($row['amount']) }}</td>
                    <td>{{ $row['note'] }}</td>
                </tr>
            @endforeach
            @for ($i = count($rows); $i < 25; $i++)
                <tr><td></td><td></td><td></td><td></td><td></td></tr>
            @endfor
        </tbody>
    </table>

    <table class="totals">
        <colgroup><col style="width:63%"><col style="width:14%"><col style="width:23%"></colgroup>
        <tr><td class="blank"></td><td>小計</td><td>¥{{ number_format($estimate->total - $taxFree) }}</td></tr>
        <tr><td class="blank"></td><td>消費税{{ $taxRate }}％</td><td>¥{{ number_format($estimate->tax) }}</td></tr>
        <tr><td class="blank"></td><td>非課税</td><td>¥{{ number_format($taxFree) }}</td></tr>
        <tr><td class="blank"></td><td>合計</td><td>¥{{ number_format($estimate->total + $estimate->tax) }}</td></tr>
    </table>

    <div class="bottom">
        <table class="stamps">
            <tr><th>担当者</th><th>上長</th><th>部門長</th></tr>
            <tr><td></td><td></td><td></td></tr>
        </table>
        <div class="limit">見積期限：発行日より1カ月</div>
    </div>
</body>
</html>
