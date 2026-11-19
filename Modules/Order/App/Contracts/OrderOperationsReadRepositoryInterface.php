<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonImmutable;

interface OrderOperationsReadRepositoryInterface
{
    public function coverage(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $asOf): array;

    public function cancellationCoverage(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf): array;

    public function invoiceBindings(int $tenantId, array $ids, CarbonImmutable $asOf): array;

    public function placed(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $after, int $limit): array;

    public function cancellation(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $after, int $limit): array;

    public function forOrders(int $tenantId, array $ids, CarbonImmutable $asOf): array;

    public function physicalReceipts(int $tenantId, array $ids, CarbonImmutable $asOf): array;

    public function lifecycle(int $tenantId, array $ids, CarbonImmutable $asOf): array;

    public function iso(?string $value): ?string;
}
