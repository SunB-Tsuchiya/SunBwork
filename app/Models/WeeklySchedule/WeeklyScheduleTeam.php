<?php

namespace App\Models\WeeklySchedule;

use App\Models\Team;
use Illuminate\Database\Eloquent\Model;

/** 週間スケジュールの対象チーム */
class WeeklyScheduleTeam extends Model
{
    protected $fillable = ['team_id', 'sort_order'];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
