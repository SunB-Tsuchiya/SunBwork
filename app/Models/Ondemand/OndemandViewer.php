<?php

namespace App\Models\Ondemand;

use Illuminate\Database\Eloquent\Model;

/** オンデマンドを見るだけできる人 */
class OndemandViewer extends Model
{
    protected $fillable = ['company_id', 'user_id', 'granted_by'];
}
