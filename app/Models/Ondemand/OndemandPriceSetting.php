<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

/** 単価の引き方の設定(会社ごと) */
class OndemandPriceSetting extends Model
{
    use UsesEstimateConnection;

    /** 用紙の値段は変わりやすいので、短い期間の実績を使う */
    public const DEFAULT_PAPER_MONTHS = 6;

    public const PAPER_MONTHS = [3, 6, 12];

    protected $fillable = ['company_id', 'paper_months', 'updated_by'];

    public static function paperMonths(int $companyId): int
    {
        return (int) (self::where('company_id', $companyId)->value('paper_months') ?? self::DEFAULT_PAPER_MONTHS);
    }

    public static function isPaper(?string $category): bool
    {
        return str_contains((string) $category, '用紙');
    }
}
