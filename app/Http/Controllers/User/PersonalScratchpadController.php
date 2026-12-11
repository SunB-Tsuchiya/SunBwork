<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\PersonalCalendarScratchpad;
use App\Models\User;
use App\Services\PersonalMonthCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PersonalScratchpadController extends Controller
{
    public function __construct(private PersonalMonthCalendar $calendar) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->owner($request);
        $scratchpad = PersonalCalendarScratchpad::forOwner($user)->first();

        return $this->scratchpadResponse($scratchpad);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->owner($request);
        $input = $request->validate([
            'scratchpad_text' => ['present', 'nullable', 'string', 'max:10000'],
            'version' => ['required', 'integer', 'min:0'],
        ]);
        $body = $input['scratchpad_text'] ?? '';

        return DB::transaction(function () use ($user, $input, $body) {
            // The owner lock also serializes competing first saves, before a scratchpad row exists.
            $lockedOwner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedOwner->company_id === (int) $user->company_id && ! $lockedOwner->is_ghost, 403);
            $scratchpad = PersonalCalendarScratchpad::forOwner($user)->first();
            if (($scratchpad?->body ?? '') === $body) {
                return $this->scratchpadResponse($scratchpad);
            }
            if (($scratchpad?->version ?? 0) !== (int) $input['version']) {
                return $this->scratchpadResponse($scratchpad, 409);
            }

            $scratchpad ??= new PersonalCalendarScratchpad([
                'company_id' => $user->company_id,
                'user_id' => $user->id,
                'version' => 0,
            ]);
            $scratchpad->body = $body;
            $scratchpad->version++;
            $scratchpad->save();

            return $this->scratchpadResponse($scratchpad);
        }, 3);
    }

    private function owner(Request $request): User
    {
        $user = $request->user();
        $context = $request->session()->get('superadmin_context.company_id');
        $this->calendar->authorize($user, $context === null ? null : (int) $context);

        return $user;
    }

    private function scratchpadResponse(?PersonalCalendarScratchpad $scratchpad, int $status = 200): JsonResponse
    {
        $data = ['body' => $scratchpad?->body ?? '', 'version' => $scratchpad?->version ?? 0];

        return response()->json($data, $status)->header('Cache-Control', 'no-store, private');
    }
}
