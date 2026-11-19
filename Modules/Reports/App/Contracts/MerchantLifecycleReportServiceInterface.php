<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

interface MerchantLifecycleReportServiceInterface
{
    public function read(?int $tenantId, ?int $vendorId, array $input): array;

    public function generate(?int $tenantId, ?int $vendorId, string $guard, int $actorId, array $input): array;

    public function status(?int $tenantId, ?int $vendorId, string $id): array;

    public function export(?int $tenantId, ?int $vendorId, string $guard, int $actorId, array $input): array;

    public function exportStatus(?int $tenantId, ?int $vendorId, string $guard, int $actorId, string $id): array;

    public function download(?int $tenantId, ?int $vendorId, string $guard, int $actorId, string $id): string;

    public function process(int $id): void;

    public function processExport(int $id): void;

    public function repair(): void;
}
