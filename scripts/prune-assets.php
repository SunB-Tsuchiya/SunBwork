<?php
// public/build の古いファイルの整理（scripts/deploy-assets.sh --prune から、さくらのサーバー上で実行される）。
// 消す対象: manifest.json に載っていない かつ 更新から DAYS 日を超えたファイル。manifest に載っているものは必ず残す。
// 環境変数: DAYS（既定30）/ MAX（消す件数の上限。超えたら中止。既定2000）/ APPLY（1で実行。0なら一覧表示のみ）
// カレントディレクトリは public/build であること。
$days = getenv('DAYS') === false || getenv('DAYS') === '' ? 30 : (int) getenv('DAYS');
$max = getenv('MAX') === false || getenv('MAX') === '' ? 2000 : (int) getenv('MAX');
$apply = getenv('APPLY') === '1';

$manifest = json_decode((string) @file_get_contents('manifest.json'), true);
if (! is_array($manifest) || count($manifest) < 10) {
    fwrite(STDERR, "ABORT: manifest.json を読めない、または件数が少なすぎます\n");
    exit(1);
}
$keep = ['manifest.json' => true];
foreach ($manifest as $e) {
    foreach (array_merge([$e['file'] ?? null], $e['css'] ?? [], $e['assets'] ?? []) as $f) {
        if ($f) {
            $keep[$f] = true;
        }
    }
}
// manifest が指すファイルが実在しないなら、manifest が壊れている可能性があるので中止
foreach (array_keys($keep) as $f) {
    if (! file_exists($f)) {
        fwrite(STDERR, "ABORT: manifest が指すファイルがありません: {$f}\n");
        exit(1);
    }
}

$limit = time() - $days * 86400;
$targets = [];
$total = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('.', FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if (! $file->isFile()) {
        continue;
    }
    $total++;
    $rel = ltrim(substr($file->getPathname(), 1), '/');
    if (isset($keep[$rel]) || $file->getMTime() >= $limit) {
        continue;
    }
    $targets[] = $rel;
}
printf("全 %d ファイル / 残す(manifest) %d / 整理対象 %d（%d日超）\n", $total, count($keep), count($targets), $days);
foreach (array_slice($targets, 0, 5) as $t) {
    echo "  例: {$t}\n";
}
if (count($targets) > $max) {
    fwrite(STDERR, "ABORT: 対象が上限 {$max} 件を超えています。内容を確認して --max を指定してください\n");
    exit(1);
}
if (! $apply) {
    exit(0);
}
$n = 0;
foreach ($targets as $t) {
    if (@unlink($t)) {
        $n++;
    }
}
printf("削除しました: %d 件\n", $n);
