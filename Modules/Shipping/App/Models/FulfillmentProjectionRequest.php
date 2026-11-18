<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Shipping\App\Enums\FulfillmentProjectionState;

final class FulfillmentProjectionRequest extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'shipment_fulfillment_projection_requests';

    protected $fillable = ['tenant_id', 'order_id', 'requested_generation', 'processed_generation', 'state',
        'attempts', 'available_at', 'last_error_class', 'blockers'];

    protected $casts = ['state' => FulfillmentProjectionState::class, 'requested_generation' => 'integer',
        'processed_generation' => 'integer', 'attempts' => 'integer', 'available_at' => 'immutable_datetime', 'blockers' => 'array'];
}
