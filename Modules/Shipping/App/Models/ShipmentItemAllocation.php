<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class ShipmentItemAllocation extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'order_id', 'manifest_id', 'shipment_id', 'order_item_id', 'quantity'];

    protected $casts = ['quantity' => 'integer'];
}
