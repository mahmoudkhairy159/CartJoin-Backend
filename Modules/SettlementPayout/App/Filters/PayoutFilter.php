<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\SettlementPayout\App\Enums\PayoutStatus;

class PayoutFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('provider', "%$search%")
                ->orWhereLike('provider_reference', "%$search%")
                ->orWhereLike('payout_number', "%$search%")
                ->orWhereLike('transfer_reference', "%$search%")
                ->orWhereLike('note', "%$search%")
                ->orWhereLike('failure_reason', "%$search%")
                ->orWhereLike('hold_reason', "%$search%")
                ->orWhereHas('settlement', function ($q) use ($search) {
                    $q->whereLike('settlement_number', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function settlementId($id)
    {
        return $this->where('settlement_id', $id);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', $id);
    }

    public function payoutNumber($number)
    {
        return $this->where('payout_number', $number);
    }

    public function transferReference($reference)
    {
        return $this->where('transfer_reference', $reference);
    }

    /**
     * Reconciliation filter: payouts stuck in processing longer than the
     * given threshold (hours). Not an automatic failure — surfaced for human
     * resolution (REQ-058-018).
     */
    public function staleProcessing($hours): static
    {
        return $this->where('status', PayoutStatus::PROCESSING->value)
            ->where('processing_at', '<=', now()->subHours((int) $hours));
    }

    /**
     * Reconciliation filter: paid payouts missing transfer evidence.
     */
    public function paidMissingEvidence(): static
    {
        return $this->where('status', PayoutStatus::PAID->value)
            ->whereNull('transfer_reference');
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('amount', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
