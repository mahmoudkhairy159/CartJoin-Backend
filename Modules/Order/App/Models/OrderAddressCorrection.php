<?php

declare(strict_types=1);

namespace Modules\Order\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;

final class OrderAddressCorrection extends Model
{
    use BelongsToCurrentTenant;

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id', 'order_id', 'actor_id', 'command_id', 'revision', 'fingerprint',
        'reason', 'before_address', 'address',
    ];

    protected $casts = [
        'revision' => 'integer',
        'before_address' => 'array',
        'address' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Order address corrections are immutable.'));
        static::deleting(fn () => throw new \LogicException('Order address corrections are immutable.'));
    }
}
