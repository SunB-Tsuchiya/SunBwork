<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

/** 年間予定の予測1件の扱い(ボードに入れた・今年は来ない) */
class OndemandForecastMark extends Model
{
    public const REGISTERED = 'registered';

    public const SKIPPED = 'skip';

    protected $fillable = ['company_id', 'client_hash', 'job_hash', 'base_date', 'status', 'ticket_id', 'updated_by'];
}
