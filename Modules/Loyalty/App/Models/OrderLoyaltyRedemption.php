<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Loyalty\App\Enums\LoyaltyOrderRedemptionStatus;
use Modules\Tenant\App\Models\Tenant;

class OrderLoyaltyRedemption extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $table = 'order_loyalty_redemptions';

    protected $fillable = [
        'tenant_id', 'public_id', 'order_id', 'loyalty_account_id', 'reservation_id',
        'redemption_transaction_id', 'program_version_id', 'currency_id',
        'points', 'value_minor', 'restored_points', 'restored_value_minor', 'status',
    ];

    protected $casts = [
        'status' => LoyaltyOrderRedemptionStatus::class,
        'points' => 'integer',
        'value_minor' => 'integer',
        'restored_points' => 'integer',
        'restored_value_minor' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function loyaltyAccount(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(LoyaltyRedemptionReservation::class, 'reservation_id');
    }

    public function redemptionTransaction(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTransaction::class, 'redemption_transaction_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(OrderLoyaltyRedemptionAllocation::class, 'order_loyalty_redemption_id');
    }
}
