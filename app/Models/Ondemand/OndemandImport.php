<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

class OndemandImport extends Model
{
    use UsesEstimateConnection;

    protected $fillable = ['company_id', 'year_from', 'year_to', 'file_count', 'line_count', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function lines()
    {
        return $this->hasMany(OndemandHistoryLine::class, 'import_id');
    }
}
