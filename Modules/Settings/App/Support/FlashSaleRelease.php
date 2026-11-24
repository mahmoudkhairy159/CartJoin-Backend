<?php

declare(strict_types=1);

namespace Modules\Settings\App\Support;

final class FlashSaleRelease
{
    public const KEY = 'flash-sales.buyer';

    public static function legacySnapshot(): array
    {
        $legacy = trim((string) config('flashsale.enabled_tenant_ids', '*'));
        $tenants = [];
        if ($legacy !== '*') {
            foreach (explode(',', $legacy) as $token) {
                $token = trim($token);
                $id = (int) $token;
                if ($id > 0 && (string) $id === $token) {
                    $tenants[] = $id;
                }
            }
        }

        return [
            'enabled' => true,
            'percentage' => $legacy === '*' ? 100 : 0,
            'tenant_ids' => self::sortedTenantIds($tenants),
            'owner' => null,
            'expires_at' => null,
            'managed' => false,
        ];
    }

    public static function sortedTenantIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids, SORT_NUMERIC);

        return $ids;
    }

    public static function bucket(int $tenantId, string $key = self::KEY): int
    {
        return (int) hexdec(substr(hash('sha256', $key.':'.$tenantId), 0, 7)) % 100;
    }
}
