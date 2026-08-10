<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Filters\PromotionFilter;
use Modules\Tenant\App\Models\Tenant;

class Promotion extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'promotions';

    protected $fillable = [
        'tenant_id',
        'name',
        'type',
        'status',
        'starts_at',
        'ends_at',
        'priority',
        'is_stackable',
        'created_by_id',
        'created_by_type',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'priority' => 'integer',
        'is_stackable' => 'boolean',
        'status' => PromotionStatus::class,
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PromotionFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(PromotionRule::class, 'promotion_id');
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(PromotionReward::class, 'promotion_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(PromotionRedemption::class, 'promotion_id');
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }
}
