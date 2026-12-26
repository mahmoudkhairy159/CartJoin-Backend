<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shipping\App\Contracts\ShipmentDeliveryExceptionRepositoryInterface;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionState;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentDeliveryException;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Prettus\Repository\Eloquent\BaseRepository;

final class ShipmentDeliveryExceptionRepository extends BaseRepository implements ShipmentDeliveryExceptionRepositoryInterface
{
    public function model(): string
    {
        return ShipmentDeliveryException::class;
    }

    public function latest(Shipment $shipment): ?ShipmentDeliveryException
    {
        return $this->forShipment($shipment)->latest('occurred_at')->latest('id')->first();
    }

    public function bySource(Shipment $shipment, string $key): ?ShipmentDeliveryException
    {
        return $this->forShipment($shipment)->where('source_key', $key)->first();
    }

    public function byAcknowledgment(Shipment $shipment, string $key): ?ShipmentDeliveryException
    {
        return $this->forShipment($shipment)->where('acknowledgment_key', $key)->first();
    }

    public function record(Shipment $shipment, array $attributes): ShipmentDeliveryException
    {
        $exception = $this->model->newQuery()->create([...$attributes, 'tenant_id' => $shipment->tenant_id, 'shipment_id' => $shipment->id]);
        if (! $exception->exists) {
            throw new \RuntimeException('Failed to persist ShipmentDeliveryException.');
        }

        return $exception;
    }

    public function previousCommandHash(Shipment $shipment, string $key): ?string
    {
        return DB::table('shipment_delivery_exception_commands')->where('tenant_id', $shipment->tenant_id)
            ->where('shipment_id', $shipment->id)->where('request_key', $key)->value('request_hash');
    }

    public function recordCommand(Shipment $shipment, ShipmentDeliveryException $exception, array $attributes): void
    {
        if (! DB::table('shipment_delivery_exception_commands')->insert([...$attributes, 'tenant_id' => $shipment->tenant_id,
            'shipment_id' => $shipment->id, 'exception_id' => $exception->id, 'created_at' => now()])) {
            throw new \RuntimeException('Failed to persist delivery exception command.');
        }
    }

    public function clearThrough(Shipment $shipment, CarbonImmutable $at): void
    {
        $this->forShipment($shipment)->whereNull('cleared_at')->where('occurred_at', '<=', $at->format('Y-m-d H:i:s.v'))
            ->whereIn('state', [ShipmentDeliveryExceptionState::ATTEMPT_FAILED->value, ShipmentDeliveryExceptionState::CANCELLED->value,
                ShipmentDeliveryExceptionState::ON_HOLD->value, ShipmentDeliveryExceptionState::INVESTIGATING->value,
                ShipmentDeliveryExceptionState::ACTION_REQUIRED->value])
            ->update(['cleared_at' => $at, 'updated_at' => now()]);
    }

    private function forShipment(Shipment $shipment): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $shipment->tenant_id)->where('shipment_id', $shipment->id);
    }

    public function assertAssignee(Shipment $shipment, int $assignee): void
    {
        TenantAdmin::query()->where('tenant_id', $shipment->tenant_id)->eligible()->whereKey($assignee)->firstOrFail();
    }

    public function updateException(ShipmentDeliveryException $exception, array $changes): void
    {
        if (! $exception->update($changes)) {
            throw new \RuntimeException('Failed to update ShipmentDeliveryException.');
        }
    }
}
