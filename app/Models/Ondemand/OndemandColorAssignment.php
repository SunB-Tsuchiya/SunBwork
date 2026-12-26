<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

class OndemandColorAssignment extends Model
{
    public const COLORS = ['indigo', 'blue', 'teal', 'green', 'yellow', 'orange', 'red', 'pink', 'purple', 'gray', 'cyan'];

    protected $fillable = ['company_id', 'color_key', 'user_id', 'sort_order'];
}
