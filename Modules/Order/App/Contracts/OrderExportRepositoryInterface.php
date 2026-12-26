<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Modules\Order\App\Models\OrderExportRequest;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Tenant\App\Models\Tenant;

interface OrderExportRepositoryInterface
{
    public function tenant(int $tenantId, bool $lock = false): Tenant;

    public function enqueue(TenantAdmin $actor, string $publicId, string $key, string $hash, array $filters, ?array $branchIds, DateTimeInterface $expiresAt): OrderExportRequest;

    public function byKey(int $tenantId, int $actorId, string $key): ?OrderExportRequest;

    public function forActor(int $tenantId, int $actorId, string $publicId): OrderExportRequest;

    public function claim(OrderExportRequest $work, string $lease): void;

    public function publish(OrderExportRequest $work, string $path): void;

    public function expire(OrderExportRequest $work): void;

    public function markFailed(OrderExportRequest $work): void;

    public function work(int $requestId): ?OrderExportRequest;

    public function orders(OrderExportRequest $request): iterable;

    public function pendingIds(): array;

    public function expired(): Collection;
}
