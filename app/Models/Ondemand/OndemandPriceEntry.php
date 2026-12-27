<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

/** 単価1件。client_key が空なら全得意先、band が -1 なら全部数 */
class OndemandPriceEntry extends Model
{
    use UsesEstimateConnection;

    protected $fillable = ['master_id', 'client_key', 'client_name', 'band', 'price', 'valid_from', 'created_by'];

    protected $casts = ['band' => 'integer', 'price' => 'float'];
}
