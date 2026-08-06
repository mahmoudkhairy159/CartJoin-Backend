<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Contracts;

interface DashboardServiceInterface
{
    public function widget(
        string $guard,
        int $actorId,
        string $key,
        string $period = 'today',
        ?int $tenantId = null,
        ?int $vendorId = null,
    ): array;
}
