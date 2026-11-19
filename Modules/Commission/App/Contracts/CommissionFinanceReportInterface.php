<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

interface CommissionFinanceReportInterface
{
    /**
     * Recognized fees and signed adjustments grouped by currency ID.
     * Bounds are UTC instants, with the end excluded. A null tenant is for
     * the platform report only; vendor reports always specify a tenant.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forPeriod(?int $tenantId, ?int $vendorId, string $from, string $to, bool $breakdown = false): array;

    public function forAdmin(int $tenantId, ?string $fromDate, ?string $toDate): array;

    /** Recognized fee and adjustment effects, signed from the vendor's perspective. */
    public function statementEffects(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): iterable;
}
