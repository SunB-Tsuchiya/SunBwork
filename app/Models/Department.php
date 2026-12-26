<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'name',
        'module',
        'area',
        'code',
        'description',
        'sort_order',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * 部署の会社
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * 部署のチーム
     */
    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /**
     * 部署の役職
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /**
     * 部署ごとのジョブフィールド設定
     */
    public function fieldConfigs(): HasMany
    {
        return $this->hasMany(DepartmentFieldConfig::class);
    }

    /**
     * アクティブな部署のみ取得
     */
    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    // オンデマンド部署かどうか。部署の種類が未設定でも、部署名で判定する(製版と同じ考え方)
    public function isOndemand(): bool
    {
        return $this->module === 'ondemand' || $this->name === 'オンデマンド';
    }

    public function scopeOndemand($query)
    {
        return $query->where(fn ($sub) => $sub->where('module', 'ondemand')->orWhere('name', 'オンデマンド'));
    }
}
