<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\ShippingProvider\App\Enums\BostaStatementReviewReason;
use Modules\ShippingProvider\App\Models\Concerns\AppendOnlyBostaStatement;

final class BostaStatementReview extends Model
{
    use AppendOnlyBostaStatement, BelongsToCurrentTenant, ImmutableTenantAssignment;

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id', 'binding_id', 'batch_id', 'entry_id', 'booking_id', 'shipment_id', 'order_id', 'payment_id',
        'tracking_number', 'currency', 'expected_amount', 'transfer_amount', 'variance_amount', 'reason', 'rechecked_by_id',
    ];

    protected $casts = [
        'expected_amount' => 'decimal:2', 'transfer_amount' => 'decimal:2', 'variance_amount' => 'decimal:2',
        'reason' => BostaStatementReviewReason::class,
    ];
}
