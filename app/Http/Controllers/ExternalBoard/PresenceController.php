<?php

namespace App\Http\Controllers\ExternalBoard;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Department;
use App\Models\ExternalBoardSession;
use App\Models\IrukaStatusOrder;
use App\Models\User;
use App\Services\ExternalBoard\ExternalBoardAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 在籍ボード外部公開（サン・ブレーン専用・読み取り専用）。
 * 社内ログインとは完全に別系統。返す項目は id / name / department / status / comment / updated_at のみ。
 */
class PresenceController extends Controller
{
    public function __construct(private readonly ExternalBoardAuthService $auth) {}

    /** ボード画面。有効な記憶クッキーがあればボード、なければメール認証画面を出す */
    public function index(Request $request): Response
    {
        $token   = $request->cookie(ExternalBoardAuthService::COOKIE_NAME);
        $session = $this->auth->findValidSession(is_string($token) ? $token : null);

        if (! $session) {
            return Inertia::render('External/PresenceBoard', [
                'authenticated' => false,
                'email'         => null,
                'departments'   => [],
                'statuses'      => [],
            ]);
        }

        $this->auth->touch($session, $request->ip());
        Cookie::queue($this->auth->makeCookie($token, $request));

        $company = $this->company();

        return Inertia::render('External/PresenceBoard', [
            'authenticated' => true,
            'email'         => $session->email,
            'departments'   => $company ? $this->departments($company) : [],
            'statuses'      => $company ? $this->statuses($company) : [],
        ]);
    }

    /**
     * メールアドレスに認証コードを送る。許可外・上限超過でも応答は同じ（列挙対策）。
     * SuperAdmin の手動承認があるアドレスは、コードなしでそのまま入れる（1回限り）。
     */
    public function requestCode(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:255']]);

        $token = $this->auth->consumeApproval($data['email'], $request->ip(), $request->userAgent());
        if ($token !== null) {
            return response()->json(['ok' => true, 'authenticated' => true])
                ->withCookie($this->auth->makeCookie($token, $request));
        }

        $this->auth->requestCode($data['email'], $request->ip());

        return response()->json(['ok' => true]);
    }

    /** コードを検証し、成功したら記憶クッキーを発行する */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'code'  => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $token = $this->auth->verifyCode($data['email'], $data['code'], $request->ip(), $request->userAgent());

        if ($token === null) {
            return response()->json(['message' => 'コードが正しくないか、期限が切れています。'], 422);
        }

        return response()->json(['ok' => true])->withCookie($this->auth->makeCookie($token, $request));
    }

    /** ボードデータ（ポーリング用）。external_board ミドルウェアで保護 */
    public function data(): JsonResponse
    {
        $company = $this->company();
        if (! $company) {
            return response()->json([]);
        }

        // 社内ボード（UserPresenceController::index）と同じ並び順: sort_order → 役職 → 雇用形態 → 名前
        $employmentPriority = ['regular' => 1, 'contract' => 2, 'dispatch' => 3, 'outsource' => 4];

        $rows = User::with(['department', 'presenceStatus', 'positionTitle'])
            ->where('company_id', $company->id)
            ->where('is_ghost', false)
            ->whereNull('ghost_owner_id')
            ->get()
            ->filter(fn (User $u) => ! ($u->presenceStatus?->is_hidden ?? false))
            ->sortBy([
                fn ($a, $b) => ($a->presenceStatus?->sort_order ?? 9999) <=> ($b->presenceStatus?->sort_order ?? 9999),
                fn ($a, $b) => ($a->positionTitle?->sort_order ?? 9999) <=> ($b->positionTitle?->sort_order ?? 9999),
                fn ($a, $b) => ($employmentPriority[$a->employment_type ?? 'regular'] ?? 99) <=> ($employmentPriority[$b->employment_type ?? 'regular'] ?? 99),
                fn ($a, $b) => $a->name <=> $b->name,
            ])
            ->values()
            // 外部に返す項目はここで明示的に限定する（メール・電話など他のカラムは含めない）
            ->map(function (User $u) {
                $ps = $u->presenceStatus;

                return [
                    'id'            => $u->id,
                    'name'          => $u->name,
                    'department_id' => $u->department_id,
                    'department'    => $u->department?->name ?? '未所属',
                    'status'        => $ps?->status ?? 'left',
                    'comment'       => $ps?->comment ?? '',
                    'updated_at'    => $ps?->updated_at?->toDateTimeString(),
                ];
            });

        return response()->json($rows);
    }

    /** この端末の記憶を解除する（ログアウト） */
    public function logout(Request $request): JsonResponse
    {
        $session = $request->attributes->get('external_board_session');
        if ($session instanceof ExternalBoardSession) {
            $session->update(['revoked_at' => now()]);
        }

        return response()->json(['ok' => true])->withCookie($this->auth->forgetCookie());
    }

    /** 公開対象はサン・ブレーンのみ */
    private function company(): ?Company
    {
        return Company::where('company_type', 'sunbrain')->orderBy('id')->first();
    }

    private function departments(Company $company): array
    {
        return Department::where('company_id', $company->id)
            ->orderBy('sort_order')
            ->get(['id', 'name'])
            ->toArray();
    }

    private function statuses(Company $company): array
    {
        return IrukaStatusOrder::getOrCreateForCompany($company->id)
            ->where('is_active', true)
            ->map(fn ($o) => [
                'slug'         => $o->slug,
                'sort_order'   => $o->sort_order,
                'custom_label' => $o->custom_label,
                'custom_color' => $o->custom_color,
            ])
            ->values()
            ->all();
    }
}
