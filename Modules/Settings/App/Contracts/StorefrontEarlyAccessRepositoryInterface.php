<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Modules\Settings\App\Models\StorefrontEarlyAccess;

interface StorefrontEarlyAccessRepositoryInterface
{
    public function findChoice(int $tenantId, string $key): ?StorefrontEarlyAccess;

    public function saveChoice(int $tenantId, string $key, bool $optedIn): StorefrontEarlyAccess;

    public function lockTenant(int $tenantId): void;
}
