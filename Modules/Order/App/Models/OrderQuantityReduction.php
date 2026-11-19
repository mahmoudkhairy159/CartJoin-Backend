<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\Order\App\Enums\OrderQuantityReductionStatus;

final class OrderQuantityReduction extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = [
        'tenant_id', 'order_id', 'actor_id', 'command_id', 'revision', 'reason',
        'fingerprint', 'lines', 'amount', 'status', 'retry_at', 'settled_at',
        'abandon_command_id', 'abandoned_by_id', 'abandoned_revision', 'abandoned_reason', 'abandoned_at',
    ];

    protected $casts = [
        'revision' => 'integer',
        'lines' => 'array',
        'amount' => 'decimal:2',
        'status' => OrderQuantityReductionStatus::class,
        'retry_at' => 'datetime',
        'settled_at' => 'datetime',
        'abandoned_revision' => 'integer',
        'abandoned_at' => 'datetime',
    ];
}
