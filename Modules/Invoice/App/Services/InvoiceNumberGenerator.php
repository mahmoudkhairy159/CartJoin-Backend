<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Enums\InvoiceSeries;
use Modules\Invoice\App\Models\InvoiceNumberSequence;
use Modules\Invoice\App\Models\InvoiceSetting;

/**
 * Gapless per-(tenant_id, series, period) sequential number allocator.
 *
 * Per research.md: the row is acquired with `SELECT ... FOR UPDATE` inside
 * its own short transaction, entered only after the triggering event
 * (payment captured / refund settled) has itself committed — a sequence
 * lock must never sit on the critical path of checkout or payment capture.
 */
class InvoiceNumberGenerator implements InvoiceNumberGeneratorInterface
{
    public function next(int $tenantId, string $series): string
    {
        $period = $this->resetPolicyFor($tenantId)->periodFor(Carbon::now());

        return DB::transaction(function () use ($tenantId, $series, $period) {
            $sequence = $this->lockedSequence($tenantId, $series, $period);
            $sequence->increment('last_number');

            return $this->formatNumber($series, $period, $sequence->last_number);
        });
    }

    /**
     * Row-locks the counter row for this (tenant_id, series, period),
     * creating it first if it does not yet exist.
     *
     * A concurrent transaction may win the race to create the row: the
     * unique (tenant_id, series, period) constraint turns the loser's insert
     * into a duplicate-key exception, which is treated as "someone else
     * already created it" and resolved by re-selecting with the lock.
     */
    protected function lockedSequence(int $tenantId, string $series, string $period): InvoiceNumberSequence
    {
        $sequence = $this->findLocked($tenantId, $series, $period);

        if ($sequence !== null) {
            return $sequence;
        }

        try {
            return InvoiceNumberSequence::create([
                'tenant_id' => $tenantId,
                'series' => $series,
                'period' => $period,
                'last_number' => 0,
            ]);
        } catch (QueryException) {
            return $this->findLocked($tenantId, $series, $period)
                ?? InvoiceNumberSequence::query()
                    ->where('tenant_id', $tenantId)
                    ->where('series', $series)
                    ->where('period', $period)
                    ->lockForUpdate()
                    ->firstOrFail();
        }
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

    protected function formatNumber(string $series, string $period, int $number): string
    {
        $prefix = InvoiceSeries::tryFrom($series)?->prefix() ?? strtoupper($series);

        return sprintf('%s-%s-%06d', $prefix, $period, $number);
    }

    /**
     * {@inheritDoc}
     */
    public function integrityReport(?int $tenantId = null): array
    {
        $sequences = InvoiceNumberSequence::query()
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->orderBy('tenant_id')
            ->orderBy('series')
            ->orderBy('period')
            ->get();

        return $sequences->map(function (InvoiceNumberSequence $sequence): array {
            $expectedCount = $this->expectedCountFor($sequence);

            return [
                'tenant_id' => (int) $sequence->tenant_id,
                'series' => $sequence->series,
                'period' => $sequence->period,
                'last_number' => (int) $sequence->last_number,
                'expected_count' => $expectedCount,
                'gap' => $expectedCount !== (int) $sequence->last_number,
            ];
        })->values()->all();
    }

    /**
     * The number of documents actually persisted for this sequence's
     * (tenant_id, series, period), matched by the formatted-number prefix
     * that InvoiceNumberGenerator::formatNumber() would have produced — the
     * same source of truth `next()` itself relies on, so a corrupted
     * `last_number` (manually edited, or drifted by a failed transaction)
     * is caught without trusting the counter it is meant to verify.
     */
    protected function expectedCountFor(InvoiceNumberSequence $sequence): int
    {
        $isCreditNote = $sequence->series === InvoiceSeries::CREDIT_NOTE->value;
        $prefix = InvoiceSeries::tryFrom($sequence->series)?->prefix() ?? strtoupper($sequence->series);
        $pattern = sprintf('%s-%s-%%', $prefix, $sequence->period);

        if ($isCreditNote) {
            return (int) DB::table('credit_notes')
                ->where('tenant_id', $sequence->tenant_id)
                ->where('credit_note_number', 'like', $pattern)
                ->count();
        }

        return (int) DB::table('invoices')
            ->where('tenant_id', $sequence->tenant_id)
            ->where('series', $sequence->series)
            ->where('invoice_number', 'like', $pattern)
            ->count();
    }
}
