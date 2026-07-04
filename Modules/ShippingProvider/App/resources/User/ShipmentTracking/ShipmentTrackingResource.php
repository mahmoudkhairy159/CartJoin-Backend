<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\User\ShipmentTracking;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the array shape returned by ShipmentTrackingService::track(). The
 * resource exists primarily so the response envelope is consistent with the
 * rest of the API (data/ success/ statusCode/ message).
 */
class ShipmentTrackingResource extends JsonResource
{
    public function toArray($request): array
    {
        return is_array($this->resource) ? $this->resource : [];
    }
}
