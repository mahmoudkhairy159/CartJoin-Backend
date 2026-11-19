<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class MerchantWorkspaceEvent extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    public $timestamps = false;

    protected $table = 'vendor_merchant_events';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Workspace lifecycle evidence is immutable.'));
        self::deleting(fn () => throw new \LogicException('Workspace lifecycle evidence is retained.'));
    }
}
