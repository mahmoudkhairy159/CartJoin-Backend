<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class OrderOperationsCommitment extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    public $timestamps = false;

    protected $table = 'marketplace_order_operations_commitments';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Accepted operational clocks are immutable.'));
        self::deleting(fn () => throw new \LogicException('Accepted operational clocks are retained.'));
    }
}
