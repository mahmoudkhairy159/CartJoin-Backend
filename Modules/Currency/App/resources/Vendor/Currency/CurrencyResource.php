<?php

declare(strict_types=1);

namespace Modules\Currency\App\resources\Vendor\Currency;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vendor-admin facing currency resource (vendor-api guard).
 *
 * Read-only pricing/FX context for the acting vendor. Vendors never mutate
 * currency rows.
 */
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
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
