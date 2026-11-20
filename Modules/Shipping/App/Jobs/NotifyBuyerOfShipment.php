<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentDeliveryException;

final class NotifyBuyerOfShipment implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $shipmentId,
        public readonly ?ShipmentStatus $status = null,
        public readonly ?int $exceptionId = null,
    ) {
        $this->onQueue('default');
    }

    public function handle(NotificationServiceInterface $notifications): void
    {
        DB::transaction(function () use ($notifications): void {
            $shipment = Shipment::query()->where('tenant_id', $this->tenantId)->whereNull('voided_at')
                ->with(['order.user', 'tenant'])->whereKey($this->shipmentId)->lockForUpdate()->first();
            $order = $shipment?->order;
            $user = $order?->user;
            if (! $shipment) {
                return;
            }

            $canNotify = $user && $order && (int) $order->tenant_id === $this->tenantId && ! $order->is_guest_checkout;
            $exception = $this->exceptionId === null ? null : ShipmentDeliveryException::query()
                ->where('tenant_id', $this->tenantId)->where('shipment_id', $this->shipmentId)
                ->whereKey($this->exceptionId)->lockForUpdate()->first();
            if ($this->exceptionId !== null) {
                if (! $exception || $exception->buyer_notice_at !== null) {
                    return;
                }
                $exception->forceFill(['buyer_notice_at' => now()])->save();
                if (! $canNotify || (int) $shipment->deliveryException()->value('shipment_delivery_exceptions.id') !== $this->exceptionId
                    || $exception->cleared_at !== null || $exception->resolved_at !== null
                    || $shipment->verified_status === ShipmentStatus::DELIVERED) {
                    return;
                }
                $notice = 'exception';
            } else {
                $column = match ($this->status) {
                    ShipmentStatus::DISPATCHED => 'dispatch_notice_at',
                    ShipmentStatus::DELIVERED => 'delivery_notice_at',
                    default => null,
                };
                $matches = $shipment->verified_status === $this->status || ($this->status === ShipmentStatus::DISPATCHED
                    && $shipment->verified_status === ShipmentStatus::IN_TRANSIT && $shipment->shipped_at !== null);
                if ($column === null || ! $matches || $shipment->{$column} !== null
                    || ! $canNotify) {
                    return;
                }
                $shipment->forceFill([$column => now()])->save();
                $notice = $this->status === ShipmentStatus::DELIVERED ? 'delivered' : 'dispatched';
            }

            $store = (string) ($shipment->tenant?->name ?: config('app.name'));
            $translations = [];
            foreach (['en', 'ar'] as $locale) {
                $translations[$locale] = [
                    'title' => __('shipping::operations.notice-title', ['store' => $store], $locale),
                    'message' => __('shipping::operations.notice-'.$notice, ['number' => $order->order_number], $locale),
                ];
            }
            $notifications->sendToUser($user, '', '', ['database'], [
                '_notification_tenant_id' => $this->tenantId,
                'shipment_id' => $this->shipmentId,
                'order_id' => (int) $order->id,
                'order_number' => $order->order_number,
                'translations' => $translations,
            ]);
        }, 3);
    }
}
