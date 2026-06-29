<?php

declare(strict_types=1);

namespace Modules\Currency\App\resources\Admin\Currency;

use Illuminate\Http\Resources\Json\JsonResource;

class CurrencyResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'symbol' => $this->symbol,
            'exchange_rate' => (string) $this->exchange_rate,
            'is_active' => $this->is_active,
            'translations' => $this->translations,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Relationships
            'created_by_admin' => $this->whenLoaded('createdBy'),
            'updated_by_admin' => $this->whenLoaded('updatedBy'),
        ];
    }
}
