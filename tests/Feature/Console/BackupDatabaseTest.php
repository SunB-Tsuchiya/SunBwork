<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** mysqldump は偽物に差し替えるので、DBには接続しない */
class BackupDatabaseTest extends TestCase
{
    private string $work;

    private string $originalPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->work = sys_get_temp_dir() . '/backup-test-' . uniqid();
        File::ensureDirectoryExists("{$this->work}/bin");
        $this->app->useStoragePath("{$this->work}/storage");
        File::ensureDirectoryExists("{$this->work}/storage/logs");

        // 最後の引数(DB名)を出力する。名前が broken で始まるDBは途中で失敗する
        File::put("{$this->work}/bin/mysqldump", <<<'SH'
#!/bin/sh
for db; do :; done
echo "dump of $db"
case "$db" in broken*) echo "boom" >&2; exit 2;; esac
SH);
        chmod("{$this->work}/bin/mysqldump", 0755);

        $this->originalPath = getenv('PATH');
        $this->setSearchPath("{$this->work}/bin:{$this->originalPath}");

        $base = ['host' => 'db', 'port' => 3306, 'username' => 'u', 'password' => 'p'];
        config([
            'database.connections.mysql' => $base + ['database' => 'main_db'],
            'database.connections.sales' => $base + ['database' => 'sales_db'],
            'database.connections.mginbon' => $base + ['database' => ''],
            'database.connections.mitsumori' => $base + ['database' => 'estimate_db'],
            'database.connections.estimates' => $base + ['database' => 'estimate_db'],
        ]);
    }

    protected function tearDown(): void
    {
        $this->setSearchPath($this->originalPath);
        File::deleteDirectory($this->work);

        parent::tearDown();
    }

    public function test_dumps_each_database_once_and_overwrites(): void
    {
        File::ensureDirectoryExists(storage_path('app/backups'));
        File::put(storage_path('app/backups/main_db.sql.gz'), 'old');

        $this->artisan('backup:database')->assertSuccessful();

        $this->assertSame(['estimate_db.sql.gz', 'main_db.sql.gz', 'sales_db.sql.gz'], $this->backupFiles());
        $this->assertSame("dump of main_db\n", $this->read('main_db'));
    }

    public function test_keeps_previous_file_and_continues_when_one_database_fails(): void
    {
        config(['database.connections.mysql.database' => 'broken_db']);
        File::ensureDirectoryExists(storage_path('app/backups'));
        File::put(storage_path('app/backups/broken_db.sql.gz'), 'old');

        $this->artisan('backup:database')->assertFailed();

        $this->assertSame('old', File::get(storage_path('app/backups/broken_db.sql.gz')));
        $this->assertSame("dump of sales_db\n", $this->read('sales_db'));
        $this->assertSame(['broken_db.sql.gz', 'estimate_db.sql.gz', 'sales_db.sql.gz'], $this->backupFiles());
    }

    public function test_skips_separate_estimates_database(): void
    {
        config(['database.connections.estimates.database' => 'borrowed_db']);

        $this->artisan('backup:database')->assertSuccessful();

        $this->assertNotContains('borrowed_db.sql.gz', $this->backupFiles());
    }

    public function test_weekly_keeps_two_generations_without_touching_daily_files(): void
    {
        File::ensureDirectoryExists(storage_path('app/backups/weekly'));
        File::put(storage_path('app/backups/weekly/main_db.sql.gz'), 'last week');

        $this->artisan('backup:database --weekly')->assertSuccessful();

        $this->assertSame('last week', File::get(storage_path('app/backups/weekly/main_db.prev.sql.gz')));
        $this->assertSame("dump of main_db\n", $this->read('weekly/main_db'));
        $this->assertFileDoesNotExist(storage_path('app/backups/main_db.sql.gz'));
    }

    public function test_weekly_keeps_both_generations_when_dump_fails(): void
    {
        config(['database.connections.mysql.database' => 'broken_db']);
        File::ensureDirectoryExists(storage_path('app/backups/weekly'));
        File::put(storage_path('app/backups/weekly/broken_db.sql.gz'), 'last week');
        File::put(storage_path('app/backups/weekly/broken_db.prev.sql.gz'), 'two weeks ago');

        $this->artisan('backup:database --weekly')->assertFailed();

        $this->assertSame('last week', File::get(storage_path('app/backups/weekly/broken_db.sql.gz')));
        $this->assertSame('two weeks ago', File::get(storage_path('app/backups/weekly/broken_db.prev.sql.gz')));
    }

    private function setSearchPath(string $path): void
    {
        putenv("PATH={$path}");
        $_SERVER['PATH'] = $_ENV['PATH'] = $path;
    }

    private function backupFiles(): array
    {
        $names = array_map('basename', glob(storage_path('app/backups/*')));
        sort($names);

        return $names;
    }

    private function read(string $database): string
    {
        return implode('', gzfile(storage_path("app/backups/{$database}.sql.gz")));
    }
}
