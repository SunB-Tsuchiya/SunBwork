<?php

namespace Tests\Feature;

use App\Mail\ExternalBoardCodeMail;
use App\Models\Company;
use App\Models\ExternalBoardApproval;
use App\Models\ExternalBoardSession;
use App\Models\ExternalBoardSetting;
use App\Models\User;
use App\Models\UserPresenceStatus;
use App\Services\ExternalBoard\ExternalBoardAuthService;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * 在籍ボード外部公開（EXTBOARD）。設計: z_instructions/EXTBOARD_PLAN1.md
 */
class ExternalBoardTest extends TestCase
{
    use RefreshDatabase;

    private const COOKIE = ExternalBoardAuthService::COOKIE_NAME;

    private function sunbrain(): Company
    {
        return Company::create(['name' => 'サン・ブレーン', 'code' => 'SB_' . uniqid(), 'company_type' => 'sunbrain', 'active' => true]);
    }

    /** メール認証を最後まで通し、平文トークンを返す（withCookie が自動で暗号化する） */
    private function login(string $email = 'taro@suna.co.jp'): string
    {
        Mail::fake();
        $this->postJson(route('external.presence.code'), ['email' => $email])->assertOk();

        $code = null;
        Mail::assertSent(ExternalBoardCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });

        $res = $this->postJson(route('external.presence.verify'), ['email' => $email, 'code' => $code])->assertOk();

        // 暗号化されたクッキーを復号し、検証用プレフィックスを除いた平文トークンにする
        $encrypted = $res->getCookie(self::COOKIE, false)->getValue();

        return CookieValuePrefix::remove(app('encrypter')->decrypt($encrypted, false));
    }

    public function test_data_requires_authentication(): void
    {
        $this->getJson(route('external.presence.data'))->assertStatus(401);
    }

    public function test_index_shows_login_when_unauthenticated(): void
    {
        $this->get(route('external.presence.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('External/PresenceBoard', false)->where('authenticated', false));
    }

    public function test_disallowed_domain_gets_same_response_and_no_mail(): void
    {
        Mail::fake();
        $this->postJson(route('external.presence.code'), ['email' => 'x@example.com'])
            ->assertOk()->assertExactJson(['ok' => true]);
        Mail::assertNothingSent();
    }

    public function test_code_mail_uses_the_dedicated_account_when_configured(): void
    {
        config([
            'mail.mailers.external_board.username' => 'zaiseki@sun-brain.co.jp',
            'mail.mailers.external_board.password' => 'dummy-password',
        ]);
        Mail::fake();
        $this->postJson(route('external.presence.code'), ['email' => 'taro@suna.co.jp'])->assertOk();

        Mail::assertSent(ExternalBoardCodeMail::class, fn ($m) => $m->hasTo('taro@suna.co.jp')
            && $m->mailer === 'external_board'
            && $m->hasFrom('zaiseki@sun-brain.co.jp', 'サン・ブレーン 在籍ボード'));
    }

    public function test_code_mail_falls_back_to_the_default_mailer_when_not_configured(): void
    {
        // 専用アカウント未設定: 通常の送信設定のまま、送信元も上書きしない（ログインと送信元の不一致を避ける）
        config([
            'mail.mailers.external_board.username' => null,
            'mail.mailers.external_board.password' => null,
        ]);
        Mail::fake();
        $this->postJson(route('external.presence.code'), ['email' => 'taro@suna.co.jp'])->assertOk();

        Mail::assertSent(ExternalBoardCodeMail::class, fn ($m) => $m->hasTo('taro@suna.co.jp')
            && $m->mailer === config('mail.default')
            && $m->envelope()->from === null);
    }

    public function test_dedicated_mailer_needs_both_username_and_password(): void
    {
        config(['mail.mailers.external_board.username' => 'zaiseki@sun-brain.co.jp', 'mail.mailers.external_board.password' => null]);
        $this->assertFalse(ExternalBoardCodeMail::usesDedicatedMailer());
        config(['mail.mailers.external_board.username' => null, 'mail.mailers.external_board.password' => 'x']);
        $this->assertFalse(ExternalBoardCodeMail::usesDedicatedMailer());
        config(['mail.mailers.external_board.username' => 'zaiseki@sun-brain.co.jp', 'mail.mailers.external_board.password' => 'x']);
        $this->assertTrue(ExternalBoardCodeMail::usesDedicatedMailer());
    }

    public function test_wrong_code_is_rejected(): void
    {
        Mail::fake();
        $this->postJson(route('external.presence.code'), ['email' => 'taro@suna.co.jp'])->assertOk();
        $this->postJson(route('external.presence.verify'), ['email' => 'taro@suna.co.jp', 'code' => '000000'])
            ->assertStatus(422);
    }

    public function test_full_flow_returns_only_whitelisted_fields(): void
    {
        $company = $this->sunbrain();
        $user = User::factory()->create(['company_id' => $company->id, 'name' => '山田 太郎']);
        UserPresenceStatus::create(['user_id' => $user->id, 'status' => 'present', 'comment' => '社用携帯 090-0000-0000']);

        $token = $this->login();

        $this->withCredentials()->withCookie(self::COOKIE, $token)
            ->getJson(route('external.presence.data'))
            ->assertOk()
            ->assertJsonFragment(['name' => '山田 太郎', 'comment' => '社用携帯 090-0000-0000'])
            ->assertJsonMissing(['email' => $user->email]);

        $row = $this->withCredentials()->withCookie(self::COOKIE, $token)
            ->getJson(route('external.presence.data'))->json()[0];
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'department_id', 'department', 'status', 'comment', 'updated_at'],
            array_keys($row)
        );

        // 認証後は index がボードを返す
        $this->withCredentials()->withCookie(self::COOKIE, $token)
            ->get(route('external.presence.index'))
            ->assertInertia(fn ($page) => $page->where('authenticated', true)->where('email', 'taro@suna.co.jp'));
    }

    public function test_other_company_users_are_not_exposed(): void
    {
        $sb = $this->sunbrain();
        $other = Company::create(['name' => 'サンエー印刷', 'code' => 'SA_' . uniqid(), 'company_type' => 'general', 'active' => true]);
        User::factory()->create(['company_id' => $sb->id, 'name' => 'SB社員']);
        User::factory()->create(['company_id' => $other->id, 'name' => '他社員']);

        $token = $this->login();

        $this->withCredentials()->withCookie(self::COOKIE, $token)
            ->getJson(route('external.presence.data'))
            ->assertJsonFragment(['name' => 'SB社員'])
            ->assertJsonMissing(['name' => '他社員']);
    }

    public function test_revoke_all_blocks_existing_sessions(): void
    {
        $this->sunbrain();
        $token = $this->login();
        $this->withCredentials()->withCookie(self::COOKIE, $token)->getJson(route('external.presence.data'))->assertOk();

        app(ExternalBoardAuthService::class)->revokeAll();

        $this->withCredentials()->withCookie(self::COOKIE, $token)->getJson(route('external.presence.data'))->assertStatus(401);
    }

    public function test_disabling_blocks_access(): void
    {
        $this->sunbrain();
        $token = $this->login();
        ExternalBoardSetting::current()->update(['is_enabled' => false]);

        $this->withCredentials()->withCookie(self::COOKIE, $token)->getJson(route('external.presence.data'))->assertStatus(401);
    }

    public function test_logout_revokes_this_device(): void
    {
        $this->sunbrain();
        $token = $this->login();

        $this->withCredentials()->withCookie(self::COOKIE, $token)->postJson(route('external.presence.logout'))->assertOk();

        $this->assertNotNull(ExternalBoardSession::first()->revoked_at);
        $this->withCredentials()->withCookie(self::COOKIE, $token)->getJson(route('external.presence.data'))->assertStatus(401);
    }

    public function test_expired_session_is_rejected(): void
    {
        $this->sunbrain();
        $token = $this->login();
        ExternalBoardSession::query()->update(['expires_at' => now()->subMinute()]);

        $this->withCredentials()->withCookie(self::COOKIE, $token)->getJson(route('external.presence.data'))->assertStatus(401);
    }

    // ------------------------------------------------------------
    // 管理画面（SuperAdmin）
    // ------------------------------------------------------------
    private function superAdmin(): User
    {
        return User::factory()->create(['user_role' => 'superadmin']);
    }

    public function test_admin_page_is_forbidden_for_non_superadmin(): void
    {
        $user = User::factory()->create(['user_role' => 'admin']);
        $this->actingAs($user)->get(route('superadmin.external_board.index'))->assertForbidden();
        $this->actingAs($user)->put(route('superadmin.external_board.update'), [
            'is_enabled' => false, 'allowed_domains' => ['x.jp'], 'session_days' => 5,
        ])->assertForbidden();
        $this->assertTrue(ExternalBoardSetting::current()->is_enabled);
    }

    public function test_superadmin_can_view_admin_page(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('superadmin.external_board.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('SuperAdmin/ExternalBoard/Index', false)
                ->where('setting.allowed_domains', ['suna.co.jp'])
                ->where('setting.session_days', 90));
    }

    public function test_superadmin_can_update_settings_and_domains_are_normalized(): void
    {
        $this->actingAs($this->superAdmin())->put(route('superadmin.external_board.update'), [
            'is_enabled' => false,
            'allowed_domains' => ['@SUNA.co.jp', 'suna.co.jp', 'example.com'],
            'session_days' => 30,
        ])->assertSessionHasNoErrors();

        $s = ExternalBoardSetting::current();
        $this->assertFalse($s->is_enabled);
        $this->assertSame(['suna.co.jp', 'example.com'], $s->allowed_domains);
        $this->assertSame(30, $s->session_days);
    }

    public function test_invalid_settings_are_rejected(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put(route('superadmin.external_board.update'), [
            'is_enabled' => true, 'allowed_domains' => ['not a domain'], 'session_days' => 30,
        ])->assertSessionHasErrors('allowed_domains');
        $this->actingAs($admin)->put(route('superadmin.external_board.update'), [
            'is_enabled' => true, 'allowed_domains' => ['suna.co.jp'], 'session_days' => 0,
        ])->assertSessionHasErrors('session_days');
        $this->actingAs($admin)->put(route('superadmin.external_board.update'), [
            'is_enabled' => true, 'allowed_domains' => [], 'session_days' => 30,
        ])->assertSessionHasErrors('allowed_domains');
        $this->assertSame(['suna.co.jp'], ExternalBoardSetting::current()->allowed_domains);
    }

    public function test_removing_a_domain_blocks_existing_devices(): void
    {
        $this->sunbrain();
        $token = $this->login('taro@suna.co.jp');
        $this->actingAs($this->superAdmin())->put(route('superadmin.external_board.update'), [
            'is_enabled' => true, 'allowed_domains' => ['example.com'], 'session_days' => 90,
        ])->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withCookie(self::COOKIE, $token)
            ->getJson(route('external.presence.data'))->assertStatus(401);
    }

    public function test_superadmin_can_revoke_all_and_one(): void
    {
        $this->sunbrain();
        $token = $this->login('taro@suna.co.jp');
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post(route('superadmin.external_board.sessions.revoke', ['session' => ExternalBoardSession::first()->id]))
            ->assertSessionHas('success');
        $this->assertNotNull(ExternalBoardSession::first()->revoked_at);

        $this->actingAs($admin)->post(route('superadmin.external_board.revoke_all'))->assertSessionHas('success');
        $this->assertNotNull(ExternalBoardSetting::current()->revoked_before);
    }

    public function test_approved_email_enters_without_a_code_only_once(): void
    {
        Mail::fake();
        $this->sunbrain();
        $this->actingAs($this->superAdmin())
            ->post(route('superadmin.external_board.approvals.store'), ['email' => 'Hanako@suna.co.jp'])
            ->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        $this->postJson(route('external.presence.code'), ['email' => 'hanako@suna.co.jp'])
            ->assertOk()->assertJson(['authenticated' => true])->assertCookie(self::COOKIE);
        Mail::assertNothingSent();
        $this->assertSame(1, ExternalBoardSession::where('email', 'hanako@suna.co.jp')->count());

        // 2回目は通常のコード送信になる
        $this->postJson(route('external.presence.code'), ['email' => 'hanako@suna.co.jp'])
            ->assertOk()->assertExactJson(['ok' => true]);
        Mail::assertSent(ExternalBoardCodeMail::class, 1);
    }

    public function test_expired_or_revoked_approval_does_not_let_in(): void
    {
        Mail::fake();
        $auth = app(ExternalBoardAuthService::class);

        $auth->approve('a@suna.co.jp', null);
        $this->travel(25)->hours();
        $this->assertNull($auth->consumeApproval('a@suna.co.jp', null, null));
        $this->travelBack();

        $auth->approve('b@suna.co.jp', null);
        $auth->revokeAll();
        $this->assertNull($auth->consumeApproval('b@suna.co.jp', null, null));
    }

    public function test_approval_rejects_disallowed_domain_and_non_superadmin(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('superadmin.external_board.approvals.store'), ['email' => 'x@example.com'])
            ->assertSessionHasErrors('email');
        $this->assertSame(0, ExternalBoardApproval::count());

        $this->app['auth']->forgetGuards();
        $this->post(route('superadmin.external_board.approvals.store'), ['email' => 'y@suna.co.jp']);
        $this->assertSame(0, ExternalBoardApproval::count());
    }

    public function test_internal_presence_routes_are_unchanged_and_still_require_login(): void
    {
        $this->getJson('/presence')->assertStatus(401);
    }
}
