<?php

namespace App\Models\Ondemand;

use App\Models\PrepresSalesRep;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** スケジュールボードの伝票 */
class OndemandTicket extends Model
{
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_DELETED = 'deleted';

    public const STATUS_LABELS = [
        'scheduled' => '入稿予定',
        'working' => '作業中',
        'done' => '作業完了',
        'delivered' => '納品済み',
        'deleted' => '削除',
    ];

    protected $fillable = [
        'company_id', 'user_id', 'sheet_code', 'jobcode', 'title', 'client_name', 'sales_rep', 'sales_rep_id',
        'worker_id', 'memo', 'submission_date', 'delivery_date', 'status', 'image_path', 'original_filename', 'card_color',
        'is_forecast', 'forecast_amount',
    ];

    protected $casts = [
        'submission_date' => 'date:Y/m/d',
        'delivery_date' => 'date:Y/m/d',
        'created_at' => 'datetime:Y/m/d',
        'is_forecast' => 'boolean',
        'forecast_amount' => 'float',
    ];

    protected $appends = ['image_url'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function worker()
    {
        return $this->belongsTo(User::class, 'worker_id');
    }

    public function salesRepEntry()
    {
        return $this->belongsTo(PrepresSalesRep::class, 'sales_rep_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
