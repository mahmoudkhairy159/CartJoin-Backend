<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Illuminate\Http\Request;

interface ShoppingMeasurementServiceInterface
{
    public function policy(int $tenantId): array;

    public function updatePolicy(int $tenantId, bool $enabled, int $expectedVersion): array;

    public function admit(int $tenantId, int $noticeVersion, Request $request): array;

    public function current(int $tenantId, Request $request): array;

    public function withdraw(int $tenantId, Request $request): array;

    public function cleanup(): void;
}
