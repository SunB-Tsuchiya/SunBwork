<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

/** 保存した見積書。画面の内容(案の集まり)をJSONのまま持つ */
class OndemandSheet extends Model
{
    use UsesEstimateConnection;

    protected $fillable = ['company_id', 'code', 'user_id', 'meta', 'model'];
}
