<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

class PolicyAcceptance extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'marketplace_policy_acceptances';

    protected $fillable = ['tenant_id', 'vendor_id', 'policy_id', 'policy_hash', 'accepted_by', 'accepted_at'];

    protected $casts = [
        'accepted_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Historical evidence is append-only.'));
        static::deleting(fn () => throw new \LogicException('Historical evidence is retained.'));
    }
}
