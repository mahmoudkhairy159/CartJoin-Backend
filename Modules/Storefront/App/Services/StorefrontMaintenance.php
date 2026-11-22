<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Exceptions\StorefrontMaintenanceException;
use Throwable;

final readonly class StorefrontMaintenance
{
    public function __construct(private StorefrontSettingsServiceInterface $settings) {}

    public function assertAvailable(int $tenantId): void
    {
        try {
            $settings = $this->settings->get($tenantId);
        } catch (Throwable $exception) {
            report($exception);

            throw new StorefrontMaintenanceException;
        }

        if ($settings->maintenance_mode) {
            throw new StorefrontMaintenanceException($settings->maintenance_message);
        }
    }
}
