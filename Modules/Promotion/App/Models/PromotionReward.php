<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Promotion\App\Filters\PromotionRewardFilter;
use Modules\Tenant\App\Models\Tenant;

class PromotionReward extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;

    protected $table = 'promotion_rewards';

    protected $fillable = [
        'tenant_id',
        'promotion_id',
        'reward_type',
        'payload_json',
    ];

    protected $casts = [
        'payload_json' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PromotionRewardFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }
}
