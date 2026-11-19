<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Support;

final class BillingEnvironment
{
    public static function testPaymentsAvailable(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('subscription.test_adapter_enabled');
    }
}
