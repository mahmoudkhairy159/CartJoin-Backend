<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Admin\Country;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Currency\App\resources\Admin\Currency\BaseCurrencyResource;

class CountryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'currency_id' => $this->currency_id,
            'code' => $this->code,
            'phone_code' => $this->phone_code,
            'timezone' => $this->timezone,
            'name' => $this->name,
            'currency' => $this->whenLoaded('currency', function () {
                return $this->currency
                    ? new BaseCurrencyResource($this->currency)
                    : null;
            }),
            // "name_en" => $this->translate('en')->name,
            'longitude' => $this->longitude,
            'latitude' => $this->latitude,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),

            'translations' => $this->getTranslationsArray(),
        ];
    }
}
