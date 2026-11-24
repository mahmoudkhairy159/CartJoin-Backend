<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Support;

final class BillingEnvironment
{
    public static function testPaymentsAvailable(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('subscription.test_adapter_enabled');
    }

    public static function livePaymentsAvailable(string $currency): bool
    {
        return $currency === 'EGP' && SubscriptionAmounts::policy() !== null && (bool) config('subscription.paymob.enabled')
            && filled(config('subscription.paymob.public_key')) && filled(config('subscription.paymob.secret_key'))
            && filled(config('subscription.paymob.api_key'))
            && filled(config('subscription.paymob.hmac_secret')) && (int) config('subscription.paymob.integration_id') > 0;
    }
}
