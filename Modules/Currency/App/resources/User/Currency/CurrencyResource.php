<?php

declare(strict_types=1);

namespace Modules\Currency\App\resources\User\Currency;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Storefront-facing currency resource (user-api guard).
 *
 * Exposes only the fields a customer-facing surface needs. No audit columns
 * (created_by/updated_by) leak here.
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
        ];
    }
}
