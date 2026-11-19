<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

interface OrderExportServiceInterface
{
    public function request(int $tenantId, int $actorId, array $input): array;

    public function status(int $tenantId, int $actorId, string $id): array;

    public function download(int $tenantId, int $actorId, string $id): string;

    public function process(int $requestId): void;

    public function reconcile(): void;
}
