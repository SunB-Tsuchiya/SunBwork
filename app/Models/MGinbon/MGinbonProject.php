<?php

namespace App\Models\MGinbon;

use Illuminate\Database\Eloquent\Builder;

class MGinbonProject extends MGinbonModel
{
    protected $table = 'mginbon_projects';

    protected $fillable = [
        'project_job_id', 'year', 'name', 'starts_on', 'ends_on', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'is_test' => 'boolean',
        ];
    }

    public function scopeEdition(Builder $query, bool $test = false): Builder
    {
        return $query->where('is_test', $test);
    }

    public function allowsLedgerEdits(): bool
    {
        return $this->is_test || (bool) $this->project_job_id;
    }
}
