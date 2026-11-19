<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class MerchantLifecycleEvent extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    public $timestamps = false;

    protected $table = 'tenant_merchant_events';

    protected $guarded = ['id'];

    protected $hidden = ['actor_id', 'source_key'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Merchant lifecycle evidence is immutable.'));
        self::deleting(fn () => throw new \LogicException('Merchant lifecycle evidence is retained.'));
    }
}
