<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

class OndemandJobOverride extends Model
{
    protected $fillable = ['company_id', 'client_hash', 'product_hash', 'job_hash', 'updated_by'];
}
