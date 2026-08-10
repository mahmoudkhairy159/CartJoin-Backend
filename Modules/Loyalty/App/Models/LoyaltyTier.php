<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Loyalty\App\Enums\LoyaltyQualificationMetric;
use Modules\Loyalty\App\Enums\LoyaltyTierStatus;
use Modules\Loyalty\App\Filters\LoyaltyTierFilter;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyTier extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'loyalty_tiers';

    protected $fillable = [
        'tenant_id',
        'public_id',
        'loyalty_program_id',
        'code',
        'qualification_metric',
        'threshold_value',
        'evaluation_window_days',
        'grace_period_days',
        'earn_multiplier_numerator',
        'earn_multiplier_denominator',
        'benefit_codes',
        'status',
        'sort_order',
        'effective_from',
        'effective_to',
        // legacy compat fields retained during migration
        'name',
        'min_points_required',
        'earn_multiplier',
        'benefits',
    ];

    protected $casts = [
        'qualification_metric' => LoyaltyQualificationMetric::class,
        'status' => LoyaltyTierStatus::class,
        'threshold_value' => 'integer',
        'evaluation_window_days' => 'integer',
        'grace_period_days' => 'integer',
        'earn_multiplier_numerator' => 'integer',
        'earn_multiplier_denominator' => 'integer',
        'benefit_codes' => 'array',
        'sort_order' => 'integer',
        'effective_from' => 'datetime',
        'effective_to' => 'datetime',
        // legacy
        'min_points_required' => 'integer',
        'earn_multiplier' => 'decimal:2',
        'benefits' => 'array',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(LoyaltyTierFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyProgram(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(LoyaltyTierTranslation::class, 'loyalty_tier_id');
    }
}
