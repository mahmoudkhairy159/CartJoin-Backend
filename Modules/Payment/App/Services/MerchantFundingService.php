<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CohortFundingReadInterface;
use Modules\Payment\App\Contracts\CohortFundingRepositoryInterface;
use Modules\Payment\App\Contracts\MerchantFundingEvidenceInterface;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Payment\App\Contracts\MerchantFundingRepositoryInterface;
use Modules\Payment\App\Enums\MerchantFundingEvent;
use Modules\Payment\App\Enums\MerchantFundingState;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;

final readonly class MerchantFundingService implements MerchantFundingEvidenceInterface, MerchantFundingReadInterface
{
    public function __construct(private MerchantFundingRepositoryInterface $records, private CohortFundingReadInterface $qualification, private CohortFundingRepositoryInterface $source, private TenantContextInterface $context) {}

    public function rolloutAt(): ?string
    {
        return $this->records->rolloutAt();
    }

    public function observePayment(Payment $payment, bool $isNew = false): void
    {
        $captured = [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED];
        if ($payment->status !== PaymentStatus::PAID || (! $isNew && (! $payment->wasChanged('status') || in_array($payment->getOriginal('status'), $captured, true)))) {
            return;
        }
        $this->observe((int) $payment->tenant_id, $payment->invoice_id === null ? null : (int) $payment->invoice_id, $payment->order_id === null ? null : (int) $payment->order_id, MerchantFundingEvent::PAYMENT_CAPTURE, (int) $payment->id);
    }

    public function observeOrder(Order $order, bool $isNew = false): void
    {
        if ($order->settlement_completed_at === null || (! $isNew && ! ($order->wasChanged('settlement_completed_at') && $order->getOriginal('settlement_completed_at') === null))) {
            return;
        }
        $this->observe((int) $order->tenant_id, $order->invoice_id === null ? null : (int) $order->invoice_id, $order->invoice_id === null ? (int) $order->id : null, MerchantFundingEvent::ORDER_SETTLEMENT, (int) $order->id);
    }

    private function observe(int $tenantId, ?int $invoiceId, ?int $orderId, MerchantFundingEvent $event, int $sourceId): void
    {
        if (! $this->records->available()) {
            return;
        }
        $this->scope($tenantId);
        $now = CarbonImmutable::now('UTC');
        $rollout = $this->records->rolloutAt();
        if ($rollout === null || $now->lt(CarbonImmutable::parse($rollout, 'UTC'))) {
            return;
        }
        $decision = $this->qualification->forPurchase($tenantId, $invoiceId, $orderId, $now);
        $state = match ($decision['state'] ?? null) {
            'qualified' => MerchantFundingState::QUALIFIED,'unpaid' => MerchantFundingState::UNPAID,'test' => MerchantFundingState::TEST,'unknown_time' => MerchantFundingState::UNKNOWN_TIME,default => MerchantFundingState::UNKNOWN_PROVENANCE
        };
        $ids = $this->source->targetIsValid($tenantId, $invoiceId, $orderId) ? $this->source->orders($tenantId, $invoiceId, $orderId)->pluck('id')->map(fn ($id): int => (int) $id)->all() : [];
        $settled = $state === MerchantFundingState::QUALIFIED ? array_values($decision['settled_order_ids'] ?? []) : [];
        if (($state === MerchantFundingState::QUALIFIED && $settled === []) || array_diff($settled, $ids) !== []) {
            $state = MerchantFundingState::UNKNOWN_PROVENANCE;
            $settled = [];
        }
        $row = ['tenant_id' => $tenantId, 'invoice_id' => $invoiceId, 'target_order_id' => $orderId, 'event_kind' => $event->value, 'source_id' => $sourceId, 'state' => $state->value, 'recorded_at' => $now->format('Y-m-d H:i:s.u')];
        $row['fingerprint'] = hash('sha256', json_encode([$row, $ids, $settled], JSON_THROW_ON_ERROR));
        $this->records->retain($row, $ids, $settled);
    }

    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array
    {
        $this->scope($tenantId);
        abort_unless(count($orderIds) <= 200 && array_filter($orderIds, fn ($id): bool => ! is_int($id) || $id < 1) === [], 422);
        if ($orderIds === []) {
            return [];
        }
        $result = array_fill_keys($orderIds, ['state' => 'not_observed', 'occurred_at' => null, 'recorded_at' => null, 'invoice_id' => null, 'target_order_id' => null]);
        $rollout = $this->records->rolloutAt();
        if ($rollout === null || CarbonImmutable::parse($rollout, 'UTC')->gte($knowledgeAsOf)) {
            return array_map(fn () => ['state' => 'unknown', 'occurred_at' => null, 'recorded_at' => null, 'invoice_id' => null, 'target_order_id' => null], $result);
        }
        $receipts = $this->records->receiptRows($tenantId, $orderIds, $knowledgeAsOf);
        foreach ($receipts as $id => $row) {
            $funded = CarbonImmutable::parse($row->funded_at, 'UTC');
            $recorded = CarbonImmutable::parse($row->recorded_at, 'UTC');
            if ($funded->gte($knowledgeAsOf) || $funded->gt($recorded)) {
                $result[$id]['state'] = 'unknown';

                continue;
            }
            $result[$id] = ['state' => 'observed', 'occurred_at' => $funded->format('Y-m-d\TH:i:s.uP'), 'recorded_at' => $recorded->format('Y-m-d\TH:i:s.uP'), 'invoice_id' => $row->invoice_id === null ? null : (int) $row->invoice_id, 'target_order_id' => $row->target_order_id === null ? null : (int) $row->target_order_id];
        }
        $cursor = 0;
        do {
            $page = $this->records->observationPage($tenantId, $orderIds, $knowledgeAsOf, $cursor);
            foreach ($page as $row) {
                $cursor = $row['id'];
                foreach ($row['order_ids'] as $id) {
                    if ($row['state'] === MerchantFundingState::TEST->value) {
                        $result[$id]['state'] = 'test';
                    } elseif ($result[$id]['state'] === 'not_observed' && in_array($row['state'], [MerchantFundingState::UNKNOWN_TIME->value, MerchantFundingState::UNKNOWN_PROVENANCE->value], true)) {
                        $result[$id]['state'] = 'unknown';
                    }
                }
            }
        } while (count($page) === 200);

        return $result;
    }

    public function zeroChargeCouponProof(int $tenantId, int $orderId, CarbonImmutable $knowledgeAsOf): ?array
    {
        $this->scope($tenantId);
        abort_unless($orderId > 0, 422);
        $proof = $this->source->zeroChargeCouponProof($tenantId, $orderId);
        if ($proof === null) {
            return null;
        }
        $paidAt = CarbonImmutable::parse($proof->paid_at, 'UTC');
        $settledAt = CarbonImmutable::parse($proof->settled_at, 'UTC');
        $confirmedAt = CarbonImmutable::parse($proof->confirmed_at, 'UTC');
        $paymentRecordedAt = CarbonImmutable::parse($proof->captured_observed_at, 'UTC');
        $orderRecordedAt = CarbonImmutable::parse($proof->observed_at, 'UTC');
        if ($paidAt->gt($paymentRecordedAt) || $settledAt->gt($orderRecordedAt)) {
            return null;
        }
        $occurredAt = max($paidAt, $settledAt, $confirmedAt);
        $recordedAt = max($paymentRecordedAt, $orderRecordedAt, $confirmedAt);
        if ($recordedAt->gt($knowledgeAsOf)) {
            return null;
        }

        return ['occurred_at' => $occurredAt->format('Y-m-d H:i:s.u'), 'recorded_at' => $recordedAt->format('Y-m-d H:i:s.u')];
    }

    private function scope(int $tenantId): void
    {
        abort_unless($tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
    }
}
