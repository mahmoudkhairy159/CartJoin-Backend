<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;

class LoyaltyReservationAllocation extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $table = 'loyalty_reservation_allocations';

    public const UPDATED_AT = null; // immutable after reservation terminal transition

    protected $fillable = [
        'tenant_id', 'reservation_id', 'point_lot_id', 'points', 'restored_points',
    ];

    protected $casts = [
        'points' => 'integer',
        'restored_points' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(LoyaltyRedemptionReservation::class, 'reservation_id');
    }

    public function pointLot(): BelongsTo
    {
        return $this->belongsTo(LoyaltyPointLot::class, 'point_lot_id');
    }
}
