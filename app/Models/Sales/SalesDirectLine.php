<?php

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Model;

/** 独自受注の A（作業明細）の1行。部署と作業の内訳に使う（SBDIRECT_PLAN1.md） */
class SalesDirectLine extends Model
{
    protected $connection = 'sales';

    protected $fillable = [
        'sales_direct_file_id', 'company_id', 'department_key', 'source_year', 'source_row_number', 'order_number',
        'client_name', 'product_name', 'part_name', 'category', 'item_name', 'progress', 'remarks', 'format_size',
        'color_count', 'quantity', 'unit_price', 'line_amount', 'order_amount_component',
    ];

    protected $casts = ['source_year' => 'integer', 'source_row_number' => 'integer'];
}
