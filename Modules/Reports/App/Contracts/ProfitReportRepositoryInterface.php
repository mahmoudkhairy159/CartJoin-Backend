<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

interface ProfitReportRepositoryInterface
{
    public function eachSaleBatch(?int $tenantId, ?int $vendorId, string $from, string $to, callable $consume): void;

    public function eachRefundBatch(?int $tenantId, ?int $vendorId, string $from, string $to, callable $consume): void;

    public function closedStatementMovement(?int $tenantId, ?int $vendorId, string $from, string $to): array;

    public function vendorPaid(?int $tenantId, ?int $vendorId, string $from, string $to): array;

    public function vendorReturned(?int $tenantId, ?int $vendorId, string $from, string $to): array;
}
