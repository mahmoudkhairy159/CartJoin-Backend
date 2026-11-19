<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class OrderOperationsPlacement extends Model
{
    use BelongsToCurrentTenant, ImmutableTenantAssignment;

    protected $table = 'order_operations_placements';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['occurred_at' => 'immutable_datetime', 'recorded_at' => 'immutable_datetime', 'is_test' => 'boolean'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Operational placement receipts are immutable.'));
        self::deleting(fn () => throw new \LogicException('Operational placement receipts are retained.'));
    }
}
