<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use Modules\Payment\App\Models\PaymentGateway;

final class ProviderBinding
{
    public static function fingerprint(PaymentGateway $gateway): string
    {
        // An updated credential set creates a new binding, even for the same local gateway row.
        // Hash the randomized encrypted config to keep secrets and stable account identifiers private.
        return hash('sha256', json_encode([
            $gateway->tenant_id, $gateway->id, $gateway->provider->value, $gateway->getRawOriginal('config'),
        ], JSON_THROW_ON_ERROR));
    }
}
