<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditInterface;
use Modules\Invoice\App\DTOs\InvoiceNumberAllocation;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Enums\InvoiceSeries;
use Modules\Invoice\App\Models\InvoiceNumberSequence;
use Modules\Invoice\App\Models\InvoiceSetting;
use Modules\Invoice\App\Repositories\InvoiceNumberingPolicyRepository;

/**
 * Gapless per-(tenant_id, series, period) sequential number allocator.
 *
 * Issuance locks the tenant first, then the selected counter. A rollback of
 * the document transaction also rolls back the counter increment.
 */
class InvoiceNumberGenerator implements InvoiceNumberGeneratorInterface
{
    public function __construct(private readonly InvoiceNumberingPolicyRepository $policies) {}

    public function next(int $tenantId, string $series): string
    {
        return $this->allocate($tenantId, InvoiceSeries::from($series))->number;
    }

    public function allocate(int $tenantId, InvoiceSeries $series): InvoiceNumberAllocation
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Invoice number allocation requires the document transaction.');
        }

        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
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

        $sequence = $this->findLocked($tenantId, $series->value, $period) ?? InvoiceNumberSequence::create([
            'tenant_id' => $tenantId,
            'series' => $series->value,
            'period' => $period,
            'last_number' => 0,
        ]);
        $sequence->increment('last_number');

        return new InvoiceNumberAllocation(
            $this->formatNumber($series, $period, $sequence->last_number),
            $series,
            $period,
            $sequence->last_number,
            $policy?->version ?? 1,
            $issuedAt,
        );
    }

    protected function findLocked(int $tenantId, string $series, string $period): ?InvoiceNumberSequence
    {
        return InvoiceNumberSequence::query()
            ->where('tenant_id', $tenantId)
            ->where('series', $series)
            ->where('period', $period)
            ->lockForUpdate()
            ->first();
    }

    protected function resetPolicyFor(int $tenantId): InvoiceNumberingReset
    {
        $value = InvoiceSetting::query()
            ->where('tenant_id', $tenantId)
            ->lockForUpdate()
            ->value('numbering_reset');

        if ($value === null) {
            // Mirrors invoice_settings.numbering_reset's own column default
            // (3 = monthly) for a tenant that has not saved settings yet.
            return InvoiceNumberingReset::MONTHLY;
        }

        // Eloquent's Builder::value() still hydrates the attribute through
        // the model's cast (Laravel 12), so this may already be the enum.
        if ($value instanceof InvoiceNumberingReset) {
            return $value;
        }

        return InvoiceNumberingReset::from((int) $value);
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
