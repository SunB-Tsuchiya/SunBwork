<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

/** 単価マスターの項目。見積で使うのは確認済みだけ */
class OndemandPriceMaster extends Model
{
    use UsesEstimateConnection;

    public const UNCHECKED = 'unchecked';

    public const CONFIRMED = 'confirmed';

    public const FREE = 'free';

    protected $fillable = ['company_id', 'work_hash', 'category', 'item_name', 'format_size', 'status', 'steady', 'line_count', 'updated_by'];

    public function entries()
    {
        return $this->hasMany(OndemandPriceEntry::class, 'master_id');
    }
}
