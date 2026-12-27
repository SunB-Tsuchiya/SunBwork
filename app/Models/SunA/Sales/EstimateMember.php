<?php

namespace App\Models\SunA\Sales;

use Illuminate\Database\Eloquent\Model;

/** 見積を使える人。行があれば使える */
class EstimateMember extends Model
{
    protected $table = 'suna_estimate_members';

    protected $fillable = ['company_id', 'user_id', 'granted_by'];
}
