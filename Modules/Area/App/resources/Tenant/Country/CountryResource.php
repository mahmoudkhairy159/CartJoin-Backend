<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Tenant\Country;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Currency\App\resources\Tenant\Currency\CurrencyResource as BaseCurrencyResource;

class CountryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'phone_code' => $this->phone_code,
            'timezone' => $this->timezone,
            'name' => $this->name,
            'currency' => $this->whenLoaded('currency', function () {
                return $this->currency
                    ? new BaseCurrencyResource($this->currency)
                    : null;
            }),
        ];
    }
}
