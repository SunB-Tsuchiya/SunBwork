<?php

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Model;

/** 独自受注の取込ファイルの記録（SBDIRECT_PLAN1.md）。kind: lines=A（作業明細）/ ledger=B（受注の一覧） */
class SalesDirectFile extends Model
{
    public const LINES = 'lines';

    public const LEDGER = 'ledger';

    protected $connection = 'sales';

    protected $fillable = [
        'company_id', 'kind', 'department_key', 'source_year', 'version', 'is_current',
        'original_filename', 'file_sha256', 'row_count', 'order_count', 'imported_by', 'imported_at',
    ];

    protected $casts = [
        'source_year' => 'integer',
        'version' => 'integer',
        'is_current' => 'boolean',
        'row_count' => 'integer',
        'order_count' => 'integer',
        'imported_at' => 'datetime',
    ];
}
