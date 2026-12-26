<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

/** 精算。data に、見積の元の値・直した値・理由をJSONで持つ */
class OndemandSettlement extends Model
{
    use UsesEstimateConnection;

    protected $fillable = ['company_id', 'sheet_id', 'user_id', 'order_number', 'plate_date', 'confirmed', 'data'];
}
