<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OndemandHistoryLine extends Model
{
    use UsesEstimateConnection;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['plate_date' => 'date:Y-m-d'];
    }

    /** 有効な取り込みの、指定した会社の行 */
    public function scopeActive(Builder $query, int $companyId): Builder
    {
        return $query->where('company_id', $companyId)->whereIn(
            'import_id',
            OndemandImport::query()->where('company_id', $companyId)->where('is_active', true)->select('id')
        );
    }

    /** 参考単価に使える行（0円の行は入力の誤りとみられるため除く） */
    public function scopePriceable(Builder $query): Builder
    {
        return $query->where('line_amount', '>', 0)->where('unit_price', '>', 0);
    }
}
