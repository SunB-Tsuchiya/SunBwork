<?php

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Model;

/** 独自受注の B（受注の一覧）の1行。金額と月の正（SBDIRECT_PLAN1.md） */
class SalesDirectOrder extends Model
{
    protected $connection = 'sales';

    protected $fillable = [
        'sales_direct_file_id', 'company_id', 'source_year', 'order_number', 'client_name', 'product_name',
        'order_amount', 'ordered_on', 'shipped_on', 'quantity', 'processing_type', 'manufacturing_type',
    ];

    protected $casts = [
        'source_year' => 'integer',
        'order_amount' => 'decimal:2',
        'ordered_on' => 'date:Y-m-d',
        'shipped_on' => 'date:Y-m-d',
    ];
}
