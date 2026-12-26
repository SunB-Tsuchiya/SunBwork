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
            'manual' => 'boolean', 'tax_free' => 'boolean', 'price_date' => 'date:Y-m-d',
        ];
    }

    /** 見積書の「項目」欄。指定がなければ、部品名と項目 */
    public function displayLabel(): string
    {
        return filled($this->label) ? $this->label : implode('　', array_filter([$this->part_name, $this->item_name]));
    }

    /** 見積書の「仕様」欄（判型と色数） */
    public function spec(): string
    {
        return implode('　', array_filter([$this->format_size, $this->color_count ? $this->color_count.'色' : null]));
    }
}
