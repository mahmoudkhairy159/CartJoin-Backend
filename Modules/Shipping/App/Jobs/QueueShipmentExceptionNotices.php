<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionState;
use Modules\Shipping\App\Models\ShipmentDeliveryException;

final class QueueShipmentExceptionNotices implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        ShipmentDeliveryException::query()->where('tenant_id', $this->tenantId)
            ->whereNull('buyer_notice_at')->whereNull('cleared_at')->whereNull('resolved_at')
            ->whereIn('state', [ShipmentDeliveryExceptionState::ATTEMPT_FAILED, ShipmentDeliveryExceptionState::RETURNED_TO_SENDER,
                ShipmentDeliveryExceptionState::CANCELLED, ShipmentDeliveryExceptionState::LOST, ShipmentDeliveryExceptionState::DAMAGED])
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('shipments')
                ->whereColumn('shipments.id', 'shipment_delivery_exceptions.shipment_id')
                ->where('shipments.tenant_id', $this->tenantId)->whereNull('shipments.voided_at'))
            ->orderBy('id')->limit(100)->get(['id', 'shipment_id'])
            ->each(fn (ShipmentDeliveryException $exception) => NotifyBuyerOfShipment::dispatch(
                $this->tenantId, (int) $exception->shipment_id, exceptionId: (int) $exception->id,
            ));
    }
}
