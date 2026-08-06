<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Account;

/**
 * Trusted context for resolving/creating a Wallet account (T036).
 * Tenant, user, and currency are resolved-context only — never request-owned.
 */
final readonly class WalletAccountContext
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public int $currencyId,
    ) {}

    public function toArray(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'currency_id' => $this->currencyId,
        ];
    }
}
