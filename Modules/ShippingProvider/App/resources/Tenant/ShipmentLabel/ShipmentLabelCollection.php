<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ShipmentLabelCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        // listForShipment() returns every label for one shipment as a plain
        // Collection, never a paginator — there is no page to describe, so
        // (unlike a real index endpoint) this omits the pagination block
        // rather than calling total()/perPage()/etc., which only exist on
        // AbstractPaginator and threw on this resource's actual input.
        return [
            'data' => ShipmentLabelResource::collection($this->collection),
        ];
    }
}
