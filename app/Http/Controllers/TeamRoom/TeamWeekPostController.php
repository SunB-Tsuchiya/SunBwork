<?php

namespace App\Http\Controllers\TeamRoom;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\TeamWeekPost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TeamWeekPostController extends Controller
{
    public function index(Request $request, Team $team)
    {
        app(TeamRoomController::class)->assertMember($team);

        $request->validate([
            'year' => 'required|integer',
            'week' => 'required|integer|min:1|max:53',
        ]);

        $posts = TeamWeekPost::where('team_id', $team->id)
            ->where('year', $request->year)
            ->where('week', $request->week)
            ->with('user:id,name,user_role')
            ->orderBy('created_at')
            ->get();

        return response()->json($posts->map(fn($p) => $this->present($p)));
    }

    public function store(Request $request, Team $team)
    {
        app(TeamRoomController::class)->assertMember($team);

        $validated = $request->validate([
            'year'      => 'required|integer',
            'week'      => 'required|integer|min:1|max:53',
            'body'      => 'required|string|max:2000',
            // 返信先は同じチームの削除されていない投稿に限る
            'parent_id' => ['nullable', 'integer', Rule::exists('team_week_posts', 'id')
                ->where('team_id', $team->id)
                ->whereNull('removed_at')],
        ]);

        $post = TeamWeekPost::create(array_merge($validated, [
            'team_id' => $team->id,
            'user_id' => Auth::id(),
        ]));

        $post->load('user:id,name,user_role');

        return response()->json($this->present($post), 201);
    }

    public function destroy(Team $team, TeamWeekPost $post)
    {
        app(TeamRoomController::class)->assertMember($team);
        abort_unless($post->team_id === $team->id, 404);

        if ($post->user_id !== Auth::id() && !Auth::user()->isSuperAdmin()) {
            abort(403);
        }

        DB::transaction(function () use ($post) {
            // 同時に付いた返信が連鎖削除されないよう、行をロックしてから返信の有無を確認する
            $target = TeamWeekPost::lockForUpdate()->find($post->id);
            if (!$target) {
                return;
            }

            // 返信がある場合は本文だけ消して枠を残す（他の人の返信を消さない）
            if ($target->replies()->exists()) {
                $target->update(['body' => '', 'removed_at' => now()]);
                return;
            }

            $parent = $target->parent;
            $target->delete();

            // 返信がなくなった削除済みの投稿は、上にたどって片付ける
            while ($parent && $parent->removed_at && !$parent->replies()->exists()) {
                $next = $parent->parent;
                $parent->delete();
                $parent = $next;
            }
        });

        return response()->noContent();
    }

    /** 画面に返す形式。削除済みの投稿は本文・投稿者を含めない */
    private function present(TeamWeekPost $p): array
    {
        $removed = $p->removed_at !== null;

        return [
            'id'         => $p->id,
            'body'       => $removed ? '' : $p->body,
            'parent_id'  => $p->parent_id,
            'removed'    => $removed,
            'user_id'    => $removed ? null : $p->user_id,
            'user_name'  => $removed ? null : $p->user?->name,
            'user_role'  => $removed ? null : $p->user?->user_role,
            'created_at' => $p->created_at?->format('Y-m-d H:i'),
        ];
    }
}
