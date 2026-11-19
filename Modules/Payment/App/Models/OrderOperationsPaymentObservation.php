<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;
use LogicException;

final class OrderOperationsPaymentObservation extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $guarded = ['*'];

    public $timestamps = false;

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Operational payment observations are immutable.'));
        self::deleting(fn () => throw new LogicException('Operational payment observations are immutable.'));
    }
}
