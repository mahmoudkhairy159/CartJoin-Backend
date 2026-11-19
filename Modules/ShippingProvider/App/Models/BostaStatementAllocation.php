<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\ShippingProvider\App\Models\Concerns\AppendOnlyBostaStatement;

final class BostaStatementAllocation extends Model
{
    use AppendOnlyBostaStatement, BelongsToCurrentTenant, ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id', 'binding_id', 'entry_id', 'booking_id', 'shipment_id', 'order_id', 'payment_id', 'observation_id',
    ];
}
