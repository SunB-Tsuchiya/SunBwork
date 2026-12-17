<?php

namespace App\Http\Controllers\Prepress;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Prepress\Concerns\AuthorizesPrepress;
use App\Models\Client;
use App\Services\OcrSpaceService;
use App\Services\PrepressImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class TicketOcrController extends Controller
{
    use AuthorizesPrepress;

    public function __construct(
        private PrepressImageService $imageService,
        private OcrSpaceService $ocrService,
    ) {}

    /**
     * POST /prepress/ocr/analyze
     *
     * アップロードされた画像/PDFをJPGに変換し、ocr.space APIでOCR解析する。
     * メインフォームへの一時的な解析専用エンドポイント（DBには保存しない）。
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function analyze(Request $request)
    {
        if ($request->has('pdf_diagnostic')) {
            $this->authorizePrepress($request->user(), allowOperationalRoles: true);

            return $this->recordPdfDiagnostic($request);
        }

        $this->authorizePrepress($request->user());

        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp,heic,heif,pdf', 'max:20480'],
        ]);

        $file = $request->file('image');

        // JPG変換・一時保存（PrepressImageService を流用）
        $imageMeta = $this->imageService->convertAndStore($file);

        if (!$imageMeta || empty($imageMeta['path'])) {
            return response()->json([
                'error'    => '画像の変換に失敗しました。',
                'jobcode'  => '',
                'client_name' => '',
                'title'    => '',
                'matched_clients' => [],
                'image_url' => null,
                'tmp_image_path' => null,
            ], 422);
        }

        $storagePath = $imageMeta['path'];

        // OCR解析
        $ocrResult = $this->ocrService->analyze($storagePath);

        // matched_clients に in_department フラグを付与
        $deptId = $this->getPrepressDeptId($request->user());
        $matchedClients = $ocrResult['matched_clients'] ?? [];
        if ($deptId && !empty($matchedClients)) {
            $clientIds = array_column($matchedClients, 'id');
            $inDeptIds = Client::whereIn('id', $clientIds)
                ->whereHas('departments', fn($q) => $q->where('department_id', $deptId))
                ->pluck('id')
                ->toArray();
            $matchedClients = array_map(fn($c) => array_merge($c, [
                'in_department' => in_array($c['id'], $inDeptIds, true),
            ]), $matchedClients);
        }

        return response()->json([
            'jobcode'          => $ocrResult['jobcode']     ?? '',
            'client_name'      => $ocrResult['client_name'] ?? '',
            'title'            => $ocrResult['title']       ?? '',
            'matched_clients'  => $matchedClients,
            'image_url'        => \Illuminate\Support\Facades\Storage::disk('public')->url($storagePath),
            'tmp_image_path'   => $storagePath,
            'original_filename' => $imageMeta['original_filename'] ?? $file->getClientOriginalName(),
        ]);
    }

    private function recordPdfDiagnostic(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pdf_diagnostic' => ['required', 'array:id,stage,reason,status,promise_with_resolvers,map_get_or_insert'],
            'pdf_diagnostic.id' => ['required', 'regex:/\APDF-[0-9a-f]{12}\z/'],
            'pdf_diagnostic.stage' => ['required', Rule::in([
                'file-size', 'read-file', 'load-module', 'open-pdf', 'first-page',
                'render', 'encode', 'package', 'ocr-request', 'attachment-request',
            ])],
            'pdf_diagnostic.reason' => ['required', Rule::in([
                'http-error', 'promise-with-resolvers', 'map-get-or-insert', 'worker', 'memory',
                'password', 'invalid-pdf', 'file-unreadable', 'encoding', 'syntax', 'network', 'type-error', 'unknown',
            ])],
            'pdf_diagnostic.status' => ['nullable', 'integer', 'between:100,599'],
            'pdf_diagnostic.promise_with_resolvers' => ['required', 'boolean'],
            'pdf_diagnostic.map_get_or_insert' => ['required', 'boolean'],
        ])['pdf_diagnostic'];

        $agent = substr((string) $request->userAgent(), 0, 512);
        $platform = match (true) {
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            default => 'other',
        };
        preg_match('~\b(Edg|CriOS|FxiOS)/([0-9]{1,3}(?:\.[0-9]{1,6}){0,3})~', $agent, $browser)
            || preg_match('~\b(Chrome|Firefox|Version)/([0-9]{1,3}(?:\.[0-9]{1,6}){0,3})~', $agent, $browser);

        $recorded = RateLimiter::attempt('prepress-pdf-diagnostic:'.$request->user()->getAuthIdentifier(), 30, function () use ($data, $platform, $browser) {
            Log::warning('Prepress PDF diagnostic', $data + [
                'platform' => $platform,
                'browser' => ($browser[1] ?? '') === 'Version' ? 'Safari' : ($browser[1] ?? 'other'),
                'browser_version' => $browser[2] ?? null,
            ]);
        }, 60);

        return response()->json(null, $recorded ? 204 : 429);
    }

    /**
     * POST /prepress/ocr/clients/{client}/attach-department
     *
     * ログインユーザーの部署にクライアントを紐づける（OCRモーダルから呼ぶ専用API）。
     * toggleではなく attach のみ（外すことはしない）。
     */
    public function attachClientToDepartment(Request $request, Client $client)
    {
        $this->authorizePrepress($request->user());

        $user = $request->user();
        $deptId = $this->getPrepressDeptId($user);
        if (!$deptId) {
            return response()->json(['error' => '部署が設定されていません。'], 422);
        }

        // 既に紐づいていても syncWithoutDetaching で安全に追加
        $client->departments()->syncWithoutDetaching([$deptId]);

        return response()->json(['ok' => true, 'client_name' => $client->name]);
    }

}
