<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;

final class ReturnReceiptResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'shipment_id' => $this->return_shipment_id,
            'lines' => $this->lines,
            'finalized' => $this->finalized,
            'recorded_at' => $this->created_at,
        ];
    }
}
