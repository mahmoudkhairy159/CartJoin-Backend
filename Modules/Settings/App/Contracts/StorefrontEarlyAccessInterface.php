<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

interface StorefrontEarlyAccessInterface
{
    public function available(int $tenantId): bool;

    public function offered(int $tenantId): bool;

    public function detail(int $tenantId): array;

    public function update(int $tenantId, bool $optedIn): array;
}
