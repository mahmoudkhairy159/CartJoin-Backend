<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Contracts\InvoiceNumberingPolicyRepositoryInterface;
use Modules\Invoice\App\Contracts\InvoiceRepositoryInterface;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditInterface;
use Modules\Invoice\App\DTOs\InvoiceNumberAllocation;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Enums\InvoiceSeries;

/**
 * Gapless per-(tenant_id, series, period) sequential number allocator.
 *
 * Issuance locks the tenant first, then the selected counter. A rollback of
 * the document transaction also rolls back the counter increment.
 */
class InvoiceNumberGenerator implements InvoiceNumberGeneratorInterface
{
    public function __construct(
        private readonly InvoiceNumberingPolicyRepositoryInterface $policies,
        private readonly InvoiceRepositoryInterface $invoices,
    ) {}

    public function next(int $tenantId, string $series): string
    {
        return $this->allocate($tenantId, InvoiceSeries::from($series))->number;
    }

    public function allocate(int $tenantId, InvoiceSeries $series): InvoiceNumberAllocation
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Invoice number allocation requires the document transaction.');
        }

        $this->invoices->lockTenant($tenantId);
        $issuedAt = CarbonImmutable::now('UTC');
        $policy = $this->policies->active($tenantId, $issuedAt, lock: true);
        // BE-2 item 8: the period is computed in the timezone carried by the
        // active policy version (stamped from `tenant_settings.timezone` when
        // the version was requested). Legacy rows and the `invoice_settings`
        // baseline read as UTC — the pre-BE-2 behaviour. Reading the live
        // tenant setting here would allow a mid-period boundary change;
        // versioning it through the policy prevents that.
        $period = ($policy?->numbering_reset ?? $this->resetPolicyFor($tenantId))
            ->periodFor($issuedAt->setTimezone($policy?->timezoneOrDefault() ?? 'UTC'));

        $ordinal = $this->policies->nextOrdinal($tenantId, $series->value, $period);

        return new InvoiceNumberAllocation(
            $this->formatNumber($series, $period, $ordinal),
            $series,
            $period,
            $ordinal,
            $policy?->version ?? 1,
            $issuedAt,
        );
    }

    protected function resetPolicyFor(int $tenantId): InvoiceNumberingReset
    {
        return $this->policies->lockReset($tenantId) ?? InvoiceNumberingReset::MONTHLY;
    }

    protected function formatNumber(InvoiceSeries $series, string $period, int $number): string
    {
        return sprintf('%s-%s-%06d', $series->prefix(), $period, $number);
    }

    /**
     * {@inheritDoc}
     */
    public function integrityReport(?int $tenantId = null): array
    {
        return app(InvoiceSequenceAuditInterface::class)->integrity($tenantId);
    }
}
