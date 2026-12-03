<?php

namespace App\Models\WeeklySchedule;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** 週間スケジュールの1行（週 × チーム × 担当 × 案件） */
class WeeklyScheduleRow extends Model
{
    protected $fillable = [
        'company_id', 'team_id', 'week_start', 'user_id',
        'client_name', 'client_id', 'item_name', 'project_job_id',
        'is_new', 'sales_rep_name', 'page_count', 'note', 'sort_order',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            // date のみのカラムは 'date:Y-m-d'（JST 環境で UTC 変換による 1 日ずれを防ぐ）
            'week_start' => 'date:Y-m-d',
            'is_new' => 'boolean',
        ];
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
