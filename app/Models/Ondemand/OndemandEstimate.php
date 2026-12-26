<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

class OndemandEstimate extends Model
{
    protected $fillable = [
        'company_id', 'user_id', 'estimate_date', 'client_name', 'contact', 'product_name', 'copies', 'size_label', 'color_label', 'person', 'rough', 'memo',
        'subtotal', 'adjustment', 'total', 'tax',
    ];

    protected function casts(): array
    {
        return ['estimate_date' => 'date:Y-m-d', 'rough' => 'boolean'];
    }

    public function lines()
    {
        return $this->hasMany(OndemandEstimateLine::class, 'estimate_id')->orderBy('position');
    }
}
