<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\ShippingProvider\App\Enums\BostaRemittanceReason;
use Modules\ShippingProvider\App\Enums\BostaRemittanceStatus;

final class BostaRemittanceLine extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'binding_id', 'tracking_number', 'transfer_reference', 'source_hash',
        'collected_amount', 'fee_amount', 'net_amount', 'transferred_at', 'status', 'review_reason',
        'matched_booking_id', 'order_id', 'payment_id', 'observation_id', 'submitted_by_id', 'checked_by_id', 'checked_at',
    ];

    protected $casts = [
        'collected_amount' => 'decimal:2', 'fee_amount' => 'decimal:2', 'net_amount' => 'decimal:2',
        'transferred_at' => 'immutable_date', 'checked_at' => 'immutable_datetime',
        'status' => BostaRemittanceStatus::class, 'review_reason' => BostaRemittanceReason::class,
    ];
}
