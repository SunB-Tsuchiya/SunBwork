<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

class OndemandEstimateLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'color_count' => 'float', 'quantity' => 'float', 'unit_price' => 'float',
            'manual' => 'boolean', 'price_date' => 'date:Y-m-d',
        ];
    }
}
