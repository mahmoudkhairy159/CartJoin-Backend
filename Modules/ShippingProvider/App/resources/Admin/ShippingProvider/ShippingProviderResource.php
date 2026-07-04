<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Admin\ShippingProvider;

use Illuminate\Http\Resources\Json\JsonResource;

class ShippingProviderResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'status' => (int) $this->status,
            'supports_labels' => (int) $this->supports_labels,
            'supports_tracking' => (int) $this->supports_tracking,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
