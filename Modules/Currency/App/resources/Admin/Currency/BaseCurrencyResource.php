<?php

declare(strict_types=1);

namespace Modules\Currency\App\resources\Admin\Currency;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Minimal currency shape used inside the paginated Admin collection.
 * Full-detail rows use CurrencyResource; dropdown rows use the dropdown set.
 */
class BaseCurrencyResource extends JsonResource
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
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
