<?php

namespace Tests\Integration;

use App\Http\Controllers\User\PersonalScratchpadController;
use App\Models\PersonalCalendarScratchpad;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PersonalScratchpadTest extends TestCase
{
    private Application $app;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_DATABASE') !== ':memory:') {
            throw new \RuntimeException('Run only with explicit synthetic SQLite memory configuration');
        }

        $this->app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->app->make(Kernel::class)->bootstrap();
        $this->app->make(HttpKernel::class);
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('companies', fn (Blueprint $table) => $table->id());
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->boolean('is_ghost')->default(false);
        });
        (require dirname(__DIR__, 2).'/database/migrations/2026_12_11_120000_create_personal_calendar_scratchpads_table.php')->up();
        DB::table('companies')->insert([['id' => 1], ['id' => 2]]);
        DB::table('users')->insert([
            ['id' => 1, 'company_id' => 1, 'is_ghost' => false],
            ['id' => 2, 'company_id' => 1, 'is_ghost' => false],
            ['id' => 3, 'company_id' => 2, 'is_ghost' => false],
            ['id' => 4, 'company_id' => 1, 'is_ghost' => true],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            restore_error_handler();
            restore_exception_handler();
            DB::purge('sqlite');
            $this->app->flush();
            \Illuminate\Support\Facades\Facade::clearResolvedInstances();
        }

        parent::tearDown();
    }

    public function test_empty_scratchpad_and_plain_text_can_be_read_back_by_the_owner(): void
    {
        $controller = $this->app->make(PersonalScratchpadController::class);
        $empty = $controller->show($this->request(1));
        self::assertSame(['body' => '', 'version' => 0], $empty->getData(true));
        self::assertStringContainsString('no-store', $empty->headers->get('Cache-Control'));
        self::assertSame(0, PersonalCalendarScratchpad::count());

        $text = "  打合せの日を聞く\nお店を予約\n";
        $request = $this->request(1, ['scratchpad_text' => $text, 'version' => 0]);
        $save = $this->app->make(TrimStrings::class)->handle($request, $controller->update(...));
        self::assertSame(['body' => $text, 'version' => 1], $save->getData(true));
        self::assertSame($save->getData(true), $controller->show($this->request(1))->getData(true));

        $clear = $controller->update($this->request(1, ['scratchpad_text' => null, 'version' => 1]));
        self::assertSame(['body' => '', 'version' => 2], $clear->getData(true));
        self::assertSame(1, PersonalCalendarScratchpad::count());
    }

    public function test_conflicting_and_retried_saves_do_not_overwrite_the_latest_version(): void
    {
        $controller = $this->app->make(PersonalScratchpadController::class);
        $first = $controller->update($this->request(1, ['scratchpad_text' => '最初のメモ', 'version' => 0]));
        $attempt = $controller->update($this->request(1, ['scratchpad_text' => '別の下書き', 'version' => 0]));
        self::assertSame(409, $attempt->getStatusCode());
        self::assertSame($first->getData(true), $attempt->getData(true));
        $retry = $controller->update($this->request(1, ['scratchpad_text' => '最初のメモ', 'version' => 0]));
        self::assertSame(200, $retry->getStatusCode());
        self::assertSame($first->getData(true), $retry->getData(true));

        $controller->update($this->request(1, ['scratchpad_text' => '更新内容', 'version' => 1]));
        $stale = $controller->update($this->request(1, ['scratchpad_text' => '古い内容', 'version' => 1]));
        self::assertSame(409, $stale->getStatusCode());
        self::assertSame(['body' => '更新内容', 'version' => 2], $stale->getData(true));
        self::assertSame(1, PersonalCalendarScratchpad::count());
    }

    public function test_save_is_scoped_to_the_authenticated_owner_and_company_context(): void
    {
        $controller = $this->app->make(PersonalScratchpadController::class);
        $controller->update($this->request(1, ['scratchpad_text' => '本人用', 'version' => 0]));
        $controller->update($this->request(2, [
            'scratchpad_text' => '別の人用', 'version' => 0, 'user_id' => 1, 'company_id' => 2,
        ]));
        self::assertSame('本人用', $controller->show($this->request(1))->getData(true)['body']);
        self::assertSame('別の人用', $controller->show($this->request(2))->getData(true)['body']);
        self::assertSame('', $controller->show($this->request(3))->getData(true)['body']);
        self::assertSame(1, (int) PersonalCalendarScratchpad::where('user_id', 2)->value('company_id'));

        foreach ([$this->request(1, ['scratchpad_text' => '別会社選択中', 'version' => 1], 2), $this->request(4)] as $request) {
            foreach (['show', 'update'] as $action) {
                try {
                    $controller->$action($request);
                    self::fail('Expected calendar authorization to deny access.');
                } catch (HttpException $exception) {
                    self::assertSame(403, $exception->getStatusCode());
                }
            }
        }
    }

    public function test_missing_text_cannot_clear_a_saved_scratchpad(): void
    {
        $controller = $this->app->make(PersonalScratchpadController::class);
        $controller->update($this->request(1, ['scratchpad_text' => '保存済み', 'version' => 0]));
        try {
            $controller->update($this->request(1, ['version' => 1]));
            self::fail('Expected the update to require a text field.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('scratchpad_text', $exception->errors());
        }
        self::assertSame('保存済み', $controller->show($this->request(1))->getData(true)['body']);
    }

    private function request(int $id, array $input = [], ?int $context = null): Request
    {
        $request = Request::create('/personal-calendar/scratchpad', $input ? 'PUT' : 'GET', $input);
        $request->setUserResolver(fn () => User::withoutGlobalScopes()->findOrFail($id));
        $session = new Store('synthetic', new ArraySessionHandler(120));
        if ($context !== null) {
            $session->put('superadmin_context.company_id', $context);
        }
        $request->setLaravelSession($session);

        return $request;
    }
}
