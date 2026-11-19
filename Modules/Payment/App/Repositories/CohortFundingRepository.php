<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Models\CohortPaymentEvidence;

final class CohortFundingRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return CohortPaymentEvidence::class;
    }

    public function observePayment(array $source, ?array $capture): void
    {
        DB::transaction(function () use ($source, $capture): void {
            DB::table('cohort_payment_evidence')->insertOrIgnore($source);
            $query = DB::table('cohort_payment_evidence')->where('tenant_id', $source['tenant_id'])->where('payment_id', $source['payment_id']);
            $original = (clone $query)->lockForUpdate()->first();
            $valid = $source['source_valid'] === 1;
            foreach (['invoice_id', 'order_id', 'payment_intent_id', 'currency_id'] as $field) {
                $valid = $valid && $original->{$field} == $source[$field];
            }
            if (! $valid) {
                (clone $query)->update(['source_valid' => 0]);
            }
            if ($source['is_test'] === 1) {
                (clone $query)->update(['is_test' => 1]);
            }
            if ($capture !== null) {
                // A conflicting pre-capture group remains unknown; it never funds either target.
                $query->where('captured', 0)->update($capture);
            }
        });
    }

    public function observeOrder(array $source): void
    {
        DB::table('cohort_order_funding_evidence')->insertOrIgnore($source);
    }

    public function payments(int $tenantId, ?int $invoiceId, ?int $orderId): Collection
    {
        return $this->group(DB::table('cohort_payment_evidence'), $tenantId, $invoiceId, $orderId)->get();
    }

    public function settlements(int $tenantId, ?int $invoiceId, ?int $orderId): Collection
    {
        $query = DB::table('cohort_order_funding_evidence')->where('tenant_id', $tenantId);

        return ($invoiceId !== null ? $query->where('invoice_id', $invoiceId) : $query->where('order_id', $orderId)->whereNull('invoice_id'))->get();
    }

    public function hasPayment(int $tenantId, int $paymentId): bool
    {
        return DB::table('cohort_payment_evidence')->where('tenant_id', $tenantId)->where('payment_id', $paymentId)->exists();
    }

    public function orders(int $tenantId, ?int $invoiceId, ?int $orderId): Collection
    {
        $query = DB::table('orders')->where('tenant_id', $tenantId);

        return ($invoiceId !== null ? $query->where('invoice_id', $invoiceId) : $query->where('id', $orderId)->whereNull('invoice_id'))
            ->get(['id', 'tenant_id', 'invoice_id', 'settlement_completed_at', 'payment_status', 'status']);
    }

    public function sourcePayments(int $tenantId, ?int $invoiceId, ?int $orderId): Collection
    {
        return $this->group(DB::table('payments'), $tenantId, $invoiceId, $orderId)->get(['id', 'status', 'paid_at']);
    }

    public function intentIsTest(int $tenantId, ?int $intentId): bool
    {
        if ($intentId === null) {
            return false;
        }
        $intent = DB::table('payment_intents')->where('tenant_id', $tenantId)->where('id', $intentId)->first(['provider_intent_id', 'metadata']);
        $metadata = $intent ? json_decode((string) $intent->metadata, true) : null;

        return str_starts_with((string) ($intent?->provider_intent_id ?? ''), 'CJTEST-') || in_array($metadata['is_test'] ?? false, [true, 1, '1'], true);
    }

    public function targetIsValid(int $tenantId, ?int $invoiceId, ?int $orderId): bool
    {
        if (($invoiceId === null) === ($orderId === null)) {
            return false;
        }

        return $invoiceId !== null
            ? DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $invoiceId)->exists()
            : DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->whereNull('invoice_id')->exists();
    }

    public function intentMatches(int $tenantId, ?int $intentId, ?int $invoiceId, ?int $orderId, int $currencyId): bool
    {
        if ($intentId === null) {
            return true;
        }

        return $this->group(DB::table('payment_intents'), $tenantId, $invoiceId, $orderId)
            ->where('id', $intentId)->where('currency_id', $currencyId)->exists();
    }

    private function group($query, int $tenantId, ?int $invoiceId, ?int $orderId)
    {
        $query->where('tenant_id', $tenantId);

        return $invoiceId !== null
            ? $query->where('invoice_id', $invoiceId)->whereNull('order_id')
            : $query->where('order_id', $orderId)->whereNull('invoice_id');
    }
}
