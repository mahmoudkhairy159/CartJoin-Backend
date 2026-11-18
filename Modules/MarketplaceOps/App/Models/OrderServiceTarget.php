<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\MarketplaceOps\App\Enums\DispatchEvidence;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Enums\ServiceTargetReason;

class OrderServiceTarget extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'marketplace_order_service_targets';

    protected $attributes = ['monitoring_reason' => 2];

    protected $fillable = ['tenant_id', 'vendor_id', 'order_id', 'policy_id', 'acceptance_id', 'policy_hash', 'confirmed_at', 'dispatch_due_at', 'dispatched_at', 'dispatch_evidence', 'cancelled_at', 'cancellation_actor_type', 'cancellation_actor_id', 'monitoring_reason'];

    protected $casts = [
        'confirmed_at' => 'immutable_datetime',
        'dispatch_due_at' => 'immutable_datetime',
        'dispatched_at' => 'immutable_datetime',
        'dispatch_evidence' => DispatchEvidence::class,
        'cancelled_at' => 'immutable_datetime',
        'cancellation_actor_type' => OperationsActorType::class,
        'monitoring_reason' => ServiceTargetReason::class,
    ];
}
