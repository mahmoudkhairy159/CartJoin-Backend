<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Repositories\PaymentRepository;
use Modules\Shipping\App\Contracts\PackingManifestRepositoryInterface;
use Modules\ShippingProvider\App\Enums\BostaStatementReviewReason as Reason;
use Modules\ShippingProvider\App\Repositories\BostaRemittanceRepository;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class BostaStatementEvidenceResolver
{
    public function __construct(
        private BostaRemittanceRepository $remittances,
        private PaymentRepository $payments,
        private PackingManifestRepositoryInterface $packing,
    ) {}

    public function resolve(int $tenantId, int $bindingId, string $tracking, bool $lock): array
    {
        $evidence = [
            'booking_id' => null, 'shipment_id' => null, 'order_id' => null, 'payment_id' => null,
            'observation_id' => null, 'collected_amount' => null, 'collected_on' => null, 'reason' => null,
        ];
        $bookings = $this->remittances->bookingsForTracking($tenantId, $bindingId, $tracking);
        if ($bookings->count() > 1) {
            return [...$evidence, 'reason' => Reason::AMBIGUOUS_BOOKING];
        }
        $booking = $bookings->first();
        if ($booking === null || $tracking !== $booking->tracking_number) {
            return [...$evidence, 'reason' => Reason::BOOKING_NOT_FOUND];
        }

        $shipment = DB::table('shipments')->where('tenant_id', $tenantId)->where('id', $booking->shipment_id)
            ->first(['id', 'order_id', 'vendor_id']);
        $order = $shipment === null ? null : Order::where('tenant_id', $tenantId)->whereKey($shipment->order_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if ($order === null || (int) $order->vendor_id !== (int) $shipment->vendor_id) {
            return [...$evidence, 'reason' => Reason::BOOKING_NOT_FOUND];
        }

        $evidence = [...$evidence, 'booking_id' => (int) $booking->id, 'shipment_id' => (int) $shipment->id, 'order_id' => (int) $order->id];
        if ($this->remittances->existingMatch($tenantId, (int) $booking->id)) {
            return [...$evidence, 'reason' => Reason::ALREADY_REMITTED];
        }
        $parcels = $this->packing->parcels($order, $lock)->whereNull('voided_at');
        $invoiceHasOtherOrders = $order->invoice_id !== null && Order::where('tenant_id', $tenantId)
            ->where('invoice_id', $order->invoice_id)->whereKeyNot($order->id)->exists();
        if ($parcels->count() !== 1 || (int) $parcels->first()->id !== (int) $shipment->id || $invoiceHasOtherOrders) {
            return [...$evidence, 'reason' => Reason::CHARGE_MISMATCH];
        }
        $currency = DB::table('currencies')->where('id', $order->currency_id)->value('code');
        if ($currency !== 'EGP' || bccomp($booking->cod_due, '0', 2) <= 0) {
            return [...$evidence, 'reason' => Reason::CHARGE_MISMATCH];
        }
        $delivery = $this->remittances->latestDelivery($booking);
        if ($delivery === null || ! $delivery->corroborated || $delivery->cod_collected === null
            || bccomp((string) $delivery->cod_collected, $booking->cod_due, 2) !== 0) {
            return [...$evidence, 'reason' => Reason::COLLECTION_UNVERIFIED];
        }
        $payment = $this->payments->latestForFulfillment($order, $lock);
        if ($payment === null || $payment->provider !== PaymentGatewayProvider::COD) {
            return [...$evidence, 'reason' => Reason::APPROVAL_MISSING];
        }
        $evidence['payment_id'] = (int) $payment->id;
        if (! in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true)
            || $payment->paid_at === null || $payment->confirmed_by_id === null || $payment->confirmed_by_type !== TenantAdmin::class
            || (int) $payment->currency_id !== (int) $order->currency_id
            || bccomp($payment->amount, $booking->cod_due, 2) !== 0) {
            return [...$evidence, 'reason' => Reason::APPROVAL_MISSING];
        }

        return [...$evidence, 'observation_id' => (int) $delivery->id, 'collected_amount' => $booking->cod_due,
            'collected_on' => CarbonImmutable::parse($delivery->occurred_at, 'UTC')->setTimezone('Africa/Cairo')->toDateString()];
    }
}
