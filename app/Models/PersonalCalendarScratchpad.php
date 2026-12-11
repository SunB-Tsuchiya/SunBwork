<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PersonalCalendarScratchpad extends Model
{
    protected $fillable = ['company_id', 'user_id', 'body', 'version'];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    public function scopeForOwner(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id)->where('company_id', $user->company_id);
    }
}
