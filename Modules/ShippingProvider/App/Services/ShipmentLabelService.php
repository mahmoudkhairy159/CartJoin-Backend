<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelServiceInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Repositories\ShipmentLabelRepository;

class ShipmentLabelService extends BaseService implements ShipmentLabelServiceInterface
{
    public function __construct(
        private readonly ShipmentLabelRepository $labelRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->labelRepository;
    }

    public function listForShipment(int $tenantId, int $shipmentId): Collection
    {
        return ShipmentLabel::query()
            ->where('tenant_id', $tenantId)
            ->where('shipment_id', $shipmentId)
            ->with('provider')
            ->latest('id')
            ->get();
    }

    public function createForShipment(int $tenantId, int $shipmentId, array $data): ShipmentLabel
    {
        $data['tenant_id'] = $tenantId;
        $data['shipment_id'] = $shipmentId;

        $label = $this->labelRepository->createOne($data);

        if (! $label) {
            throw new \Exception(__('basemodule::app.create-failed'));
        }

        return $label;
    }

    /**
     * @throws \Exception when the label does not exist or is owned by another tenant.
     */
    public function findOneForTenant(int $tenantId, int $id): ShipmentLabel
    {
        $label = ShipmentLabel::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (! $label) {
            throw new \Exception(__('basemodule::app.not-found'));
        }

        return $label;
    }
}
