<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Payment\App\Contracts\OrderOperationsPaymentEvidenceInterface;
use Modules\Payment\App\Contracts\OrderOperationsPaymentProvenanceReadInterface;
use Modules\Payment\App\Contracts\OrderOperationsPaymentRepositoryInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Repositories\CohortFundingRepository;

final readonly class OrderOperationsPaymentProvenanceService implements OrderOperationsPaymentEvidenceInterface, OrderOperationsPaymentProvenanceReadInterface
{
    public function __construct(private OrderOperationsPaymentRepositoryInterface $records,
        private CohortFundingRepository $source, private TenantContextInterface $context) {}

    public function observe(Payment $payment, bool $isNew): void
    {
        if (! Schema::hasTable('order_operations_payment_observations')) {
            return;
        }
        $captured = in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true);
        $wasCaptured = in_array($payment->getOriginal('status'), [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true);
        $newCapture = $captured && (($isNew && $payment->status === PaymentStatus::PAID)
            || (! $isNew && $payment->wasChanged('status') && ! $wasCaptured && $payment->status === PaymentStatus::PAID));
        $amount = (string) $payment->amount;
        $amountValid = preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount) === 1 && bccomp($amount, '99999999.99', 2) <= 0;
        $row = [
            'tenant_id' => (int) $payment->tenant_id, 'payment_id' => (int) $payment->id,
            'invoice_id' => $payment->invoice_id, 'order_id' => $payment->order_id,
            'payment_intent_id' => $payment->payment_intent_id, 'currency_id' => (int) $payment->currency_id,
            'is_test' => (in_array($payment->metadata['is_test'] ?? false, [true, 1, '1'], true)
                || str_starts_with((string) $payment->provider_transaction_id, 'CJTEST-')
                || $this->source->intentIsTest((int) $payment->tenant_id, $payment->payment_intent_id)) ? 1 : 0,
            'source_valid' => ($amountValid && $this->source->targetIsValid((int) $payment->tenant_id, $payment->invoice_id, $payment->order_id)
                && $this->source->intentMatches((int) $payment->tenant_id, $payment->payment_intent_id, $payment->invoice_id, $payment->order_id, (int) $payment->currency_id)) ? 1 : 0,
            'capture_observed' => $newCapture && $amountValid && bccomp($amount, '0.00', 2) > 0 ? 1 : 0,
            'capture_unknown' => $captured && (! $newCapture || ! $amountValid) ? 1 : 0,
            'paid_at' => $payment->paid_at?->utc()->format('Y-m-d H:i:s.u'),
        ];
        if ($captured && $row['source_valid'] === 0) {
            $row['capture_unknown'] = 1;
        }
        $row['fingerprint'] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
        $row['recorded_at'] = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
        $this->records->append($row);
    }

    public function forOrders(int $tenantId, array $targets, CarbonImmutable $knowledgeAsOf): array
    {
        abort_if($tenantId < 1 || ($this->context->id() !== null && $this->context->id() !== $tenantId), 404);
        if (count($targets) > 200) {
            throw new InvalidArgumentException('At most 200 frozen targets are allowed.');
        }
        $rollout = $this->records->rolloutAt();
        $result = [];
        foreach ($targets as $target) {
            if (! is_int($target['order_id'] ?? null) || $target['order_id'] < 1
                || ! array_key_exists('invoice_id', $target)
                || ($target['invoice_id'] !== null && (! is_int($target['invoice_id']) || $target['invoice_id'] < 1))) {
                throw new InvalidArgumentException('Positive frozen order and nullable invoice IDs are required.');
            }
            if (isset($result[$target['order_id']])) {
                throw new InvalidArgumentException('Duplicate order targets.');
            }
            $result[$target['order_id']] = $this->outcome($this->coveredPlacement($target, $rollout, $knowledgeAsOf) ? 'no_capture' : 'unknown');
        }
        if ($targets === []) {
            return [];
        }
        if (! Schema::hasTable('order_operations_payment_observations')) {
            return array_map(fn () => $this->outcome('unknown'), $result);
        }
        $rows = $this->records->observations($tenantId, array_column($targets, 'order_id'), array_values(array_filter(array_column($targets, 'invoice_id'))), $knowledgeAsOf);
        if ($rows->count() > 4000) {
            return array_map(fn () => $this->outcome('unknown'), $result);
        }
        foreach ($targets as $target) {
            foreach ($rows->groupBy('payment_id') as $history) {
                $matches = fn ($row) => $target['invoice_id'] !== null
                    ? (int) $row->invoice_id === $target['invoice_id'] && $row->order_id === null
                    : (int) $row->order_id === $target['order_id'] && $row->invoice_id === null;
                if (! $history->contains($matches)) {
                    continue;
                }
                $first = $history->first();
                $valid = $history->every(function ($row) use ($first, $matches): bool {
                    foreach (['invoice_id', 'order_id', 'payment_intent_id', 'currency_id'] as $field) {
                        if ($row->{$field} != $first->{$field}) {
                            return false;
                        }
                    }

                    return $matches($row) && (int) $row->source_valid === 1;
                });
                $capture = $history->first(fn ($row) => (int) $row->capture_observed === 1);
                $state = 'no_capture';
                if ($capture !== null) {
                    $state = ! $valid || ((int) $capture->is_test === 0 && $history->contains(fn ($row) => (int) $row->is_test === 1)) || ($capture->paid_at !== null && (CarbonImmutable::parse($capture->paid_at, 'UTC')->greaterThanOrEqualTo($knowledgeAsOf)
                        || CarbonImmutable::parse($capture->paid_at, 'UTC')->greaterThan(CarbonImmutable::parse($capture->recorded_at, 'UTC'))))
                        ? 'unknown' : ((int) $capture->is_test === 1 ? 'test' : 'live');
                } elseif ($history->contains(fn ($row) => (int) $row->capture_unknown === 1)) {
                    $state = 'unknown';
                }
                $current = $result[$target['order_id']]['state'];
                // A proven captured test is sufficient exclusion; uncertainty never becomes genuine.
                if ($state === 'test' || ($current !== 'test' && ($state === 'unknown' || ($state === 'live' && $current === 'no_capture')))) {
                    $result[$target['order_id']] = $this->outcome($state);
                }
            }
        }

        return $result;
    }

    private function coveredPlacement(array $target, ?string $rollout, CarbonImmutable $cutoff): bool
    {
        $placed = $target['placement_recorded_at'] ?? null;
        if (! is_string($placed) || ! preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?$/D', $placed) || $rollout === null) {
            return false;
        }
        try {
            $instant = CarbonImmutable::parse($placed, 'UTC');

            // Same-precision ordering is uncertain; rollout cannot manufacture missing captures.
            return $instant->gt(CarbonImmutable::parse($rollout, 'UTC')) && $instant->lt($cutoff);
        } catch (\Throwable) {
            return false;
        }
    }

    private function outcome(string $state): array
    {
        return ['is_test' => $state === 'test', 'provenance_known' => $state !== 'unknown', 'state' => $state];
    }
}
