<?php

namespace App\Services;

use App\Http\Controllers\Concerns\CalculatesEventTime;
use App\Models\Event;
use App\Models\User;
use App\Models\UserPresenceStatus;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CalendarPresenceSync
{
    use CalculatesEventTime;

    private const STATUSES = [
        'conference' => 'meeting', 'meeting_internal' => 'discussion',
        'meeting_client' => 'discussion', 'customer_visit' => 'out',
        'client_visit' => 'client_reception', 'outing' => 'out',
    ];

    public function sync(int $companyId, Collection $users): void
    {
        $users = $users->filter(fn ($user) => (int) $user->company_id === $companyId
            && !$user->is_ghost && !$user->ghost_owner_id && !$user->presenceStatus?->is_hidden);
        if ($users->isEmpty()) return;
        $now = Carbon::now('Asia/Tokyo');
        $active = Event::whereIn('user_id', $users->pluck('id'))
            ->whereHas('eventItemType', fn ($q) => $q->whereIn('slug', array_keys(self::STATUSES)))
            ->where('starts_at', '<=', $now->copy()->addHours(9)->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $now->copy()->subHours(9)->format('Y-m-d H:i:s'))
            ->with(['eventItemType', 'projectJobAssignment:id,job_type'])->get()
            ->map(function ($event) use ($now) {
                $start = $this->resolveJstCarbon($event, 'starts_at');
                $end = $this->resolveJstCarbon($event, 'ends_at');
                return $start && $end && $start->lte($now) && $end->gt($now)
                    ? ['user_id' => $event->user_id, 'id' => $event->id, 'start' => $start,
                        'status' => self::STATUSES[$event->eventItemType->slug]] : null;
            })->filter()->sort(function ($a, $b) {
                return $b['start']->getTimestamp() <=> $a['start']->getTimestamp() ?: $b['id'] <=> $a['id'];
            })->groupBy('user_id');

        foreach ($users as $user) {
            $event = $active->get($user->id)?->first();
            if (!$event && $user->presenceStatus?->status_source !== 'calendar') continue;
            DB::transaction(function () use ($user, $companyId, $event) {
                // Re-read under locks so a manual change made during polling is preserved.
                if (!User::whereKey($user->id)->where('company_id', $companyId)->lockForUpdate()->first()) return;
                $presence = UserPresenceStatus::where('user_id', $user->id)->lockForUpdate()->first();
                if ($presence?->is_hidden) return;
                if (!$event) {
                    if ($presence?->status_source === 'calendar') {
                        $presence->update(['status' => 'present', 'status_source' => 'manual']);
                    }
                    return;
                }
                if ($presence?->status_source === 'manual' && $presence->status_changed_at
                    && $presence->status_changed_at->gte($event['start'])) return;
                if ($presence?->status === $event['status'] && $presence->status_source === 'calendar') return;
                UserPresenceStatus::updateOrCreate(['user_id' => $user->id], [
                    'status' => $event['status'], 'status_source' => 'calendar', 'updated_by_id' => $user->id,
                ]);
            }, 3);
        }
    }
}
