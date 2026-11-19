<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Tenant\Order;

use Illuminate\Http\Resources\Json\JsonResource;

final class OrderAddressCorrectionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'revision' => $this->revision,
            'reason' => $this->reason,
            'before_address' => $this->before_address,
            'address' => $this->address,
            'actor_id' => $this->actor_id,
            'created_at' => $this->created_at,
        ];
    }
}
