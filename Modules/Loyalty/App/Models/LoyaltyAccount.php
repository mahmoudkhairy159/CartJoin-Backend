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
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Filters\LoyaltyAccountFilter;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class LoyaltyAccount extends Model
{
    use BelongsToCurrentTenant;
    use Filterable,
        HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'loyalty_accounts';

    protected $fillable = [
        'tenant_id',
        'public_id',
        'user_id',
        'loyalty_program_id',
        'tier_id',
        'status',
        'points_balance',
        'reserved_points',
        'lifetime_points_earned',
        'qualifying_points',
        'qualifying_spend_minor',
        'tier_qualified_at',
        'tier_expires_at',
        'lock_version',
        'last_activity_at',
    ];

    protected $casts = [
        'status' => LoyaltyAccountStatus::class,
        'points_balance' => 'integer',
        'reserved_points' => 'integer',
        'lifetime_points_earned' => 'integer',
        'qualifying_points' => 'integer',
        'qualifying_spend_minor' => 'integer',
        'tier_qualified_at' => 'datetime',
        'tier_expires_at' => 'datetime',
        'lock_version' => 'integer',
        'last_activity_at' => 'datetime',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(LoyaltyAccountFilter::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function loyaltyProgram(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTier::class, 'tier_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class, 'loyalty_account_id');
    }

    public function pointLots(): HasMany
    {
        return $this->hasMany(LoyaltyPointLot::class, 'loyalty_account_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(LoyaltyRedemptionReservation::class, 'loyalty_account_id');
    }

    public function tierHistories(): HasMany
    {
        return $this->hasMany(LoyaltyTierHistory::class, 'loyalty_account_id');
    }

    public function adjustmentRequests(): HasMany
    {
        return $this->hasMany(LoyaltyAdjustmentRequest::class, 'loyalty_account_id');
    }

    /**
     * Derived spendable balance ? never stored.
     */
    public function availablePoints(): int
    {
        return max(0, (int) $this->points_balance - (int) $this->reserved_points);
    }
}
