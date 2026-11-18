<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Vendor\ShipmentLabel;

use Illuminate\Http\Resources\Json\JsonResource;

final class LabelProviderResource extends JsonResource
{
    public function toArray($request): array
    {
        return ['id' => $this->resource['id'], 'name' => $this->resource['name'], 'code' => $this->resource['code'], 'label_mode' => $this->resource['label_mode'], 'is_test' => $this->resource['is_test']];
    }
}
