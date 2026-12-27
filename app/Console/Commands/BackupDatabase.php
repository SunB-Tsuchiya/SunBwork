<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class BackupDatabase extends Command
{
    /** バックアップ対象の接続。同じDBを指す接続は1回だけ取る */
    private const CONNECTIONS = ['mysql', 'sales', 'mginbon', 'mitsumori', 'estimates'];

    protected $signature = 'backup:database
        {--weekly : 週間バックアップ。weekly/に今回分と前回分(.prev)の2世代を残す}';

    protected $description = '管理している全DBをmysqldumpでgzip圧縮し、storage/app/backupsにDBごとに1ファイルで上書き保存する';

    public function handle(): int
    {
        $weekly = (bool) $this->option('weekly');
        $directory = storage_path($weekly ? 'app/backups/weekly' : 'app/backups');
        File::ensureDirectoryExists($directory);

        $failed = false;

        foreach ($this->targets() as $name => $connection) {
            $database = $connection['database'];

            try {
                $path = "{$directory}/{$database}.sql.gz";
                $this->dump($connection, $path, $weekly ? "{$directory}/{$database}.prev.sql.gz" : null);

                $sizeMb = round(filesize($path) / 1024 / 1024, 2);
                $this->info("バックアップ完了: {$path} ({$sizeMb} MB)");
                Log::info("[backup:database] バックアップ完了: {$path} ({$sizeMb} MB)");
            } catch (Throwable $e) {
                // 1つ失敗しても残りのDBは続ける
                $failed = true;
                $this->error("バックアップ失敗: {$database}（接続 {$name}）: {$e->getMessage()}");
                Log::error("[backup:database] バックアップ失敗: {$database}（接続 {$name}）: {$e->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * 対象の接続一覧。DB名が未設定の接続は飛ばし、ホスト・ポート・DB名が同じものはまとめる。
     * 手元の estimates は読み取り専用で借りている別システムのDBなので対象外
     * （専用の設定がない本番では mitsumori と同じDBになる）。
     */
    private function targets(): array
    {
        $targets = [];

        foreach (self::CONNECTIONS as $name) {
            $connection = config("database.connections.{$name}");

            if (empty($connection['database'])) {
                continue;
            }

            if ($name === 'estimates' && $connection !== config('database.connections.mitsumori')) {
                continue;
            }

            $key = "{$connection['host']}:{$connection['port']}/{$connection['database']}";
            $targets[$key] ??= [$name, $connection];
        }

        return array_column($targets, 1, 0);
    }

    /** 一時ファイルに書き出し、最後まで成功したときだけ前回のファイルを上書きする */
    private function dump(array $connection, string $path, ?string $previousPath): void
    {
        $tmpPath = "{$path}.tmp";

        $process = new Process([
            'mysqldump',
            '--host=' . $connection['host'],
            '--port=' . $connection['port'],
            '--user=' . $connection['username'],
            '--single-transaction',
            '--quick',
            '--no-tablespaces',
            $connection['database'],
        ]);
        $process->setEnv(['MYSQL_PWD' => (string) $connection['password']]);
        $process->setTimeout(1800);

        $gz = gzopen($tmpPath, 'wb9');

        if ($gz === false) {
            throw new RuntimeException("一時ファイルを作れません: {$tmpPath}");
        }

        // 個人情報を含むので、本人だけが読めるようにする
        chmod($tmpPath, 0600);

        try {
            $writeFailed = false;

            $process->run(function (string $type, string $buffer) use ($gz, &$writeFailed): void {
                if ($type === Process::OUT && gzwrite($gz, $buffer) !== strlen($buffer)) {
                    $writeFailed = true;
                }
            });

            $closed = gzclose($gz);
            $gz = null;

            if (! $process->isSuccessful()) {
                throw new RuntimeException(trim($process->getErrorOutput()) ?: 'mysqldump が失敗しました');
            }

            if ($writeFailed || ! $closed) {
                throw new RuntimeException('書き込みに失敗しました（容量不足の可能性）');
            }

            // 新しいバックアップが成功したときだけ、今あるファイルを前回分に繰り下げる
            if ($previousPath !== null && File::exists($path) && ! rename($path, $previousPath)) {
                throw new RuntimeException("前回分に繰り下げられません: {$previousPath}");
            }

            if (! rename($tmpPath, $path)) {
                throw new RuntimeException("上書きできません: {$path}");
            }
        } finally {
            if ($gz !== null) {
                gzclose($gz);
            }
            File::delete($tmpPath);
        }
    }
}
