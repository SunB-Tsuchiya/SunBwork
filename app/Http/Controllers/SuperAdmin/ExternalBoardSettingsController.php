<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\ExternalBoardApproval;
use App\Models\ExternalBoardSession;
use App\Models\ExternalBoardSetting;
use App\Services\ExternalBoard\ExternalBoardAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 在籍ボード外部公開の管理（SuperAdmin 限定）。設計: z_instructions/EXTBOARD_PLAN1.md
 */
class ExternalBoardSettingsController extends Controller
{
    private const DOMAIN_PATTERN = '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/';

    public function index(): Response
    {
        $setting = ExternalBoardSetting::current();

        $sessions = ExternalBoardSession::orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (ExternalBoardSession $s) => [
                'id'           => $s->id,
                'email'        => $s->email,
                'last_used_at' => $s->last_used_at?->format('Y-m-d H:i'),
                'created_at'   => $s->created_at?->format('Y-m-d H:i'),
                'expires_at'   => $s->expires_at?->format('Y-m-d H:i'),
                'ip'           => $s->ip,
                'user_agent'   => $s->user_agent ? Str::limit($s->user_agent, 70) : null,
                'status'       => $this->statusOf($s, $setting),
            ]);

        $active = $sessions->where('status', 'active');

        return Inertia::render('SuperAdmin/ExternalBoard/Index', [
            'setting' => [
                'is_enabled'     => $setting->is_enabled,
                'allowed_domains' => $setting->allowed_domains ?? [],
                'session_days'   => $setting->session_days,
                'revoked_before' => $setting->revoked_before?->format('Y-m-d H:i'),
            ],
            'url'      => route('external.presence.index'),
            'approvals' => ExternalBoardApproval::orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (ExternalBoardApproval $a) => [
                    'id'         => $a->id,
                    'email'      => $a->email,
                    'created_at' => $a->created_at?->format('Y-m-d H:i'),
                    'expires_at' => $a->expires_at->format('Y-m-d H:i'),
                    'used_at'    => $a->used_at?->format('Y-m-d H:i'),
                    'status'     => $a->status(),
                ]),
            'sessions' => $sessions->values(),
            'summary'  => [
                'active_devices' => $active->count(),
                'active_emails'  => $active->pluck('email')->unique()->count(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'is_enabled'      => ['required', 'boolean'],
            'allowed_domains' => ['required', 'array', 'min:1', 'max:10'],
            'allowed_domains.*' => ['required', 'string', 'max:100'],
            'session_days'    => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        // 先頭の @ を取り除き、小文字に正規化・重複排除してから形式を検証する
        $domains = collect($data['allowed_domains'])
            ->map(fn ($d) => strtolower(ltrim(trim($d), '@')))
            ->filter()
            ->unique()
            ->values();

        foreach ($domains as $d) {
            if (! preg_match(self::DOMAIN_PATTERN, $d)) {
                throw ValidationException::withMessages([
                    'allowed_domains' => "「{$d}」はドメインの形式が正しくありません（例: suna.co.jp）。",
                ]);
            }
        }
        if ($domains->isEmpty()) {
            throw ValidationException::withMessages(['allowed_domains' => '許可ドメインを1つ以上入力してください。']);
        }

        ExternalBoardSetting::current()->update([
            'is_enabled'      => $data['is_enabled'],
            'allowed_domains' => $domains->all(),
            'session_days'    => $data['session_days'],
        ]);

        return back()->with('success', '設定を保存しました。');
    }

    /** 全端末を一括失効（これ以前に認証した端末はすべて再認証が必要になる） */
    public function revokeAll(ExternalBoardAuthService $auth): RedirectResponse
    {
        $auth->revokeAll();

        return back()->with('success', 'すべての端末の記憶を失効しました。次回は全員メール認証が必要です。');
    }

    /** 端末を1台だけ失効 */
    public function revokeSession(ExternalBoardSession $session): RedirectResponse
    {
        if ($session->revoked_at === null) {
            $session->update(['revoked_at' => now()]);
        }

        return back()->with('success', "{$session->email} の端末を失効しました。");
    }

    /** 手動承認を登録する（コードメールが届かない人向け） */
    public function approve(Request $request, ExternalBoardAuthService $auth): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:255']]);
        $email = ExternalBoardAuthService::normalizeEmail($data['email']);

        if (! ExternalBoardSetting::current()->allowsEmail($email)) {
            throw ValidationException::withMessages(['email' => '許可ドメインのメールアドレスを入力してください。']);
        }

        $approval = $auth->approve($email, $request->user()?->id);

        return back()->with('success', "{$email} を登録しました。{$approval->expires_at->format('n/j H:i')} までに、公開URLでアドレスを入力すると入れます。");
    }

    /** 未使用の手動承認を取り消す */
    public function revokeApproval(ExternalBoardApproval $approval): RedirectResponse
    {
        if ($approval->used_at === null && $approval->revoked_at === null) {
            $approval->update(['revoked_at' => now()]);
        }

        return back()->with('success', "{$approval->email} の登録を取り消しました。");
    }

    private function statusOf(ExternalBoardSession $s, ExternalBoardSetting $setting): string
    {
        if ($s->revoked_at !== null || ($setting->revoked_before && $s->created_at->lte($setting->revoked_before))) {
            return 'revoked';
        }
        if ($s->expires_at->isPast()) {
            return 'expired';
        }
        if (! $setting->allowsEmail($s->email)) {
            return 'blocked_domain';
        }

        return 'active';
    }
}
