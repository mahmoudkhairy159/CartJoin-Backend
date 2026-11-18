<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Resources\Tenant;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OrderRewardWorkResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'order_id' => $this->resource['order_id'],
            'attempts' => $this->resource['attempts'],
            'needs_attention' => $this->resource['needs_attention'],
            'next_retry_at' => $this->resource['next_retry_at'],
            'updated_at' => $this->resource['updated_at'],
        ];
    }
}
