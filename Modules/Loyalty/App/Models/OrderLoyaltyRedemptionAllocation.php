<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Tenant\App\Models\Tenant;

class OrderLoyaltyRedemptionAllocation extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $table = 'order_loyalty_redemption_allocations';

    protected $fillable = [
        'tenant_id', 'order_loyalty_redemption_id', 'order_item_id', 'vendor_id',
        'points', 'value_minor', 'restored_points', 'restored_value_minor',
        'original_quantity', 'restored_quantity', 'allocation_order',
    ];

    protected $casts = [
        'points' => 'integer',
        'value_minor' => 'integer',
        'restored_points' => 'integer',
        'restored_value_minor' => 'integer',
        'original_quantity' => 'integer',
        'restored_quantity' => 'integer',
        'allocation_order' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function orderLoyaltyRedemption(): BelongsTo
    {
        return $this->belongsTo(OrderLoyaltyRedemption::class, 'order_loyalty_redemption_id');
    }
}
