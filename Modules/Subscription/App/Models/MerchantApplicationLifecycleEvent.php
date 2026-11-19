<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Models;

use Illuminate\Database\Eloquent\Model;

/** Global before provisioning; nullable scope is a frozen binding, never an automatic tenant scope. */
final class MerchantApplicationLifecycleEvent extends Model
{
    public $timestamps = false;

    protected $table = 'merchant_application_lifecycle_events';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Application lifecycle evidence is immutable.'));
        self::deleting(fn () => throw new \LogicException('Application lifecycle evidence is retained.'));
    }
}
