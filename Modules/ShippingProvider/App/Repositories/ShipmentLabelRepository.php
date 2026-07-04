<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\ShippingProvider\App\Models\ShipmentLabel;

class ShipmentLabelRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ShipmentLabel::class;
    }

    /**
     * Map request input → model attribute for label uploads.
     */
    protected function fileFields(): array
    {
        return ['label' => 'label_path'];
    }
}
