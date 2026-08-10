<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyRedemptionReservation extends Model
{
    use BelongsToCurrentTenant;
    use HasFactory;
    use ImmutableTenantAssignment;

    protected $table = 'loyalty_redemption_reservations';

    protected $fillable = [
        'tenant_id', 'public_id', 'loyalty_account_id', 'cart_id', 'order_id',
        'program_version_id', 'currency_id', 'requested_points', 'reserved_points',
        'value_minor', 'status', 'idempotency_key', 'policy_checksum',
        'expires_at', 'consumed_at', 'released_at', 'expired_at', 'metadata',
    ];

    protected $casts = [
        'status' => LoyaltyReservationStatus::class,
        'requested_points' => 'integer',
        'reserved_points' => 'integer',
        'value_minor' => 'integer',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
        'released_at' => 'datetime',
        'expired_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyAccount(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(LoyaltyReservationAllocation::class, 'reservation_id');
    }

    public function orderRedemption(): HasMany
    {
        return $this->hasMany(OrderLoyaltyRedemption::class, 'reservation_id');
    }
}
