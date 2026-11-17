<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class SubscriptionAuditEntry extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $fillable = ['tenant_id', 'action', 'actor_guard', 'actor_id', 'data'];

    protected $casts = ['data' => 'array'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \DomainException('Append-only billing evidence.'));
        self::deleting(fn () => throw new \DomainException('Append-only billing evidence.'));
    }
}
