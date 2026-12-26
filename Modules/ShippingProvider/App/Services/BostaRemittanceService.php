<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentRepositoryInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\ShippingProvider\App\Contracts\BostaCollectionRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\BostaRemittanceRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\BostaRemittanceServiceInterface;
use Modules\ShippingProvider\App\Enums\BostaRemittanceReason;
use Modules\ShippingProvider\App\Enums\BostaRemittanceStatus;
use Modules\ShippingProvider\App\Models\BostaRemittanceLine;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class BostaRemittanceService implements BostaRemittanceServiceInterface
{
    public function __construct(
        private TenantContextInterface $context,
        private BostaRemittanceRepositoryInterface $statements,
        private BostaCollectionRepositoryInterface $collections,
        private OrderRepositoryInterface $orders,
        private PaymentRepositoryInterface $payments,
    ) {}

    public function list(TenantAdmin $actor, int $perPage, ?int $lineId = null): LengthAwarePaginator
    {
        return $this->statements->list($this->tenantId($actor), $perPage, $lineId);
    }

    public function bindings(TenantAdmin $actor): array
    {
        return $this->statements->bindings($this->tenantId($actor));
    }

    public function import(TenantAdmin $actor, int $bindingId, array $rows): array
    {
        $tenantId = $this->tenantId($actor);
        $normalized = [];
        foreach ($rows as $index => $input) {
            $row = [
                'tracking_number' => trim($input['tracking_number']),
                'transfer_reference' => trim($input['transfer_reference']),
                'collected_amount' => bcadd($input['collected_amount'], '0', 2),
                'fee_amount' => bcadd($input['fee_amount'], '0', 2),
                'net_amount' => bcadd($input['net_amount'], '0', 2),
                'transferred_at' => $input['transferred_at'],
            ];
            if (bccomp($row['collected_amount'], '0', 2) <= 0
                || bccomp(bcadd($row['fee_amount'], $row['net_amount'], 2), $row['collected_amount'], 2) !== 0) {
                throw ValidationException::withMessages(["rows.{$index}.net_amount" => __('shippingprovider::bosta.remittance-amounts')]);
            }
            $normalized[$index] = $row;
        }

        return DB::transaction(function () use ($tenantId, $bindingId, $normalized, $actor): array {
            $this->statements->lockTenant($tenantId);
            if (! $this->statements->bindingExists($tenantId, $bindingId, lock: true)) {
                throw new ModelNotFoundException;
            }
            $results = [];
            foreach ($normalized as $row) {
                $existing = $this->statements->bySource($tenantId, $bindingId, $row);
                $hash = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
                if ($existing) {
                    abort_unless(hash_equals($existing->source_hash, $hash), 409, __('shippingprovider::bosta.remittance-conflict'));
                    $results[] = ['line' => $existing, 'replayed' => true];

                    continue;
                }
                $line = new BostaRemittanceLine([
                    ...$row, 'tenant_id' => $tenantId, 'binding_id' => $bindingId, 'source_hash' => $hash,
                    'submitted_by_id' => $actor->id,
                ]);
                $results[] = ['line' => $this->check($line, (int) $actor->id), 'replayed' => false];
            }

            return $results;
        }, 3);
    }

    public function retry(TenantAdmin $actor, int $id): BostaRemittanceLine
    {
        $tenantId = $this->tenantId($actor);

        return DB::transaction(function () use ($tenantId, $actor, $id): BostaRemittanceLine {
            $this->statements->lockTenant($tenantId);
            $line = $this->statements->lockedLine($tenantId, $id);

            return $line->status === BostaRemittanceStatus::MATCHED ? $line : $this->check($line, (int) $actor->id);
        }, 3);
    }

    private function check(BostaRemittanceLine $line, int $actorId): BostaRemittanceLine
    {
        $line->fill(['checked_by_id' => $actorId, 'checked_at' => now()]);
        $bookings = $this->statements->bookings($line);
        if ($bookings->count() > 1) {
            return $this->attention($line, BostaRemittanceReason::AMBIGUOUS_BOOKING);
        }
        $booking = $bookings->first();
        if (! $booking || $booking->tracking_number !== $line->tracking_number) {
            return $this->attention($line, BostaRemittanceReason::BOOKING_NOT_FOUND);
        }
        $tenantId = (int) $line->tenant_id;
        $shipment = $this->collections->shipment($tenantId, (int) $booking->shipment_id);
        if ($shipment?->order_id === null || $shipment->voided_at !== null) {
            return $this->attention($line, BostaRemittanceReason::BOOKING_NOT_FOUND);
        }
        $order = $this->orders->lockedForMutation($tenantId, (int) $shipment->order_id);
        if ((int) $order->vendor_id !== (int) $shipment->vendor_id) {
            return $this->attention($line, BostaRemittanceReason::BOOKING_NOT_FOUND);
        }
        $line->order_id = $order->id;
        if ($this->statements->existingMatch($tenantId, (int) $booking->id)
            || $this->statements->existingStatementAllocation($tenantId, (int) $line->binding_id, (int) $booking->id)) {
            return $this->attention($line, BostaRemittanceReason::ALREADY_REMITTED);
        }
        $currency = $this->collections->currencyCode((int) $order->currency_id);
        if (bccomp((string) $booking->cod_due, $line->collected_amount, 2) !== 0 || $currency !== 'EGP') {
            return $this->attention($line, BostaRemittanceReason::CHARGE_MISMATCH);
        }
        $delivery = $this->collections->latestDelivery($tenantId, (int) $booking->id);
        if (! $delivery || ! $delivery->corroborated || $delivery->cod_collected === null
            || bccomp((string) $delivery->cod_collected, $line->collected_amount, 2) !== 0) {
            return $this->attention($line, BostaRemittanceReason::COLLECTION_UNVERIFIED);
        }
        if (CarbonImmutable::parse($delivery->occurred_at, 'UTC')->setTimezone('Africa/Cairo')->toDateString()
            > $line->transferred_at->toDateString()) {
            return $this->attention($line, BostaRemittanceReason::TIMING_MISMATCH);
        }
        $payment = $this->payments->latestForFulfillment($order);
        if (! $payment || $payment->provider !== PaymentGatewayProvider::COD
            || ! in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true)
            || $payment->paid_at === null || $payment->confirmed_by_id === null || $payment->confirmed_by_type === null
            || (int) $payment->currency_id !== (int) $order->currency_id
            || bccomp((string) $payment->amount, $line->collected_amount, 2) !== 0) {
            return $this->attention($line, BostaRemittanceReason::APPROVAL_MISSING);
        }

        $line->fill([
            'status' => BostaRemittanceStatus::MATCHED, 'review_reason' => null,
            'matched_booking_id' => $booking->id, 'payment_id' => $payment->id, 'observation_id' => $delivery->id,
        ]);

        return $this->statements->saveLine($line);
    }

    private function attention(BostaRemittanceLine $line, BostaRemittanceReason $reason): BostaRemittanceLine
    {
        $line->fill(['status' => BostaRemittanceStatus::ATTENTION, 'review_reason' => $reason]);

        return $this->statements->saveLine($line);
    }

    private function tenantId(TenantAdmin $actor): int
    {
        $tenantId = $this->context->id();
        if ($tenantId === null || (int) $actor->tenant_id !== $tenantId) {
            throw new ModelNotFoundException;
        }
        if (! $actor->hasPermission('shipping-providers.reconcile-cod')) {
            throw new AuthorizationException;
        }

        return $tenantId;
    }
}
