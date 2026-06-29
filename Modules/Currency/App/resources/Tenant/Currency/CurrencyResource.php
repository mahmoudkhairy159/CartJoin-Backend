<?php

declare(strict_types=1);

namespace Modules\Currency\App\resources\Tenant\Currency;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tenant-admin facing currency resource (tenant-api guard).
 *
 * Tenant admins read the global currency catalog to pick their store's active
 * currency via tenant_settings.currency_id; they never mutate currency rows.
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
