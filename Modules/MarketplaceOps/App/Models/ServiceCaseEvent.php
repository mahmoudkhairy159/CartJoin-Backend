<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Enums\ServiceCaseEventKind;
use Modules\MarketplaceOps\App\Enums\ServiceCaseStatus;

class ServiceCaseEvent extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'marketplace_service_case_events';

    protected $fillable = ['tenant_id', 'vendor_id', 'case_id', 'event_kind', 'actor_type', 'actor_id', 'from_status', 'to_status', 'result_revision', 'idempotency_key', 'payload_hash', 'note', 'changes', 'occurred_at'];

    protected $casts = [
        'changes' => 'array',
        'event_kind' => ServiceCaseEventKind::class,
        'actor_type' => OperationsActorType::class,
        'from_status' => ServiceCaseStatus::class,
        'to_status' => ServiceCaseStatus::class,
        'result_revision' => 'integer',
        'occurred_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Historical evidence is append-only.'));
        static::deleting(fn () => throw new \LogicException('Historical evidence is retained.'));
    }
}
