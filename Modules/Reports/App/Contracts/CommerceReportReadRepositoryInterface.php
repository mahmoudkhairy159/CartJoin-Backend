<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Illuminate\Support\Collection;

interface CommerceReportReadRepositoryInterface
{
    public function currencyCodes(array $currencyIds): Collection;

    public function capturedByCurrency(?int $tenantId, ?int $vendorId, string $start, string $end): Collection;

    public function capturedByProvider(?int $tenantId, ?int $vendorId, string $start, string $end): Collection;

    public function settledByCurrency(?int $tenantId, ?int $vendorId, string $start, string $end): Collection;

    public function orders(?int $tenantId, ?int $vendorId, string $start, string $end): array;

    public function inventory(?int $tenantId, ?int $vendorId): array;

    public function payments(?int $tenantId, ?int $vendorId, string $start, string $end): array;

    public function shipping(?int $tenantId, ?int $vendorId, string $start, string $end): array;

    public function users(?int $tenantId, ?int $vendorId, string $start, string $end): array;

    public function products(?int $tenantId, ?int $vendorId, string $start, string $end): Collection;

    public function refunds(?int $tenantId, ?int $vendorId, string $start, string $end): array;
}
