<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

use Illuminate\Support\Collection;

interface CommissionFinanceReportRepositoryInterface
{
    public function currencyCodes(array $ids): Collection;

    /** @return array{totals: Collection, vendors: Collection, vendorNames: Collection, categories: Collection} */
    public function recognizedTotals(?int $tenantId, ?int $vendorId, string $from, string $to, bool $breakdown, string $locale): array;

    public function pendingRefundCounts(?int $tenantId, ?int $vendorId, string $from, string $to): iterable;

    public function createdFees(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): Collection;

    public function createdAdjustments(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): Collection;
}
