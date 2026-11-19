<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Support;

use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Optional telemetry may fail; an engine-aborted financial transaction must be retried whole. */
final class ShoppingMeasurementTransaction
{
    public static function assertUsable(): void
    {
        if (DB::transactionLevel() > 0 && ! DB::connection()->getPdo()->inTransaction()) {
            request()->attributes->set('shopping_measurement.disabled', true);

            throw new DeadlockException('Optional measurement invalidated the parent transaction.');
        }
    }

    public static function failed(Throwable $error): void
    {
        request()->attributes->set('shopping_measurement.disabled', true);
        if ($error instanceof DeadlockException) {
            throw $error;
        }
        self::assertUsable();
    }
}
