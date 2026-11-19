<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Carriers;

final class BostaTransportPolicy
{
    public function allows(int $tenantId, ?bool $isTest = null): bool
    {
        return in_array((string) $tenantId, $this->eligibleTenants($isTest), true);
    }

    /** @return list<string> */
    public function eligibleTenants(?bool $isTest = null): array
    {
        $testMode = $this->testMode();
        if (! config('shippingprovider.bosta.enabled') || ($isTest !== null && $testMode !== $isTest)
            || ($testMode && ! app()->environment(['local', 'testing']))) {
            return [];
        }
        $allowlist = array_map('trim', explode(',', (string) config('shippingprovider.bosta.tenants', '')));

        return array_values(array_filter($allowlist, static fn (string $value): bool => preg_match('/^[1-9][0-9]*$/D', $value) === 1));
    }

    public function testMode(): bool
    {
        return (bool) config('shippingprovider.bosta.test_mode', true);
    }
}
