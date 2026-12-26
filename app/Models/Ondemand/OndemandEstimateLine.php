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

    /** 見積書の「項目」欄。指定がなければ、部品名・項目・判型・色数から作る */
    public function displayLabel(): string
    {
        if (filled($this->label)) {
            return $this->label;
        }

        return implode('　', array_filter([
            $this->part_name, $this->item_name, $this->format_size,
            $this->color_count ? $this->color_count.'色' : null,
        ]));
    }
}
