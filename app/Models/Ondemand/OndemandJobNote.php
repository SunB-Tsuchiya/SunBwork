<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

class OndemandJobNote extends Model
{
    use UsesEstimateConnection;

    protected $fillable = ['company_id', 'client_hash', 'job_hash', 'note', 'updated_by'];
}
