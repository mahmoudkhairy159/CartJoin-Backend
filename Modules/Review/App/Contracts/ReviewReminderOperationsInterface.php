<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ReviewReminderOperationsInterface
{
    public function deliver(int $tenantId, int $workId): void;

    public function listing(int $tenantId, int $perPage = 20): LengthAwarePaginator;

    public function assertVisible(int $tenantId, int $requestId): void;

    public function detail(int $tenantId, int $requestId, int $perPage = 20): array;

    public function retry(int $tenantId, int $requestId, int $actorId, string $reason): void;
}
