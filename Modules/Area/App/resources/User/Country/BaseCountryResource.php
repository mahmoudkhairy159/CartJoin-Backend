<?php

namespace Modules\Area\App\resources\User\Country;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseCountryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'phone_code' => $this->phone_code,
            'name' => $this->name,
            // "name_en" => $this->translate('en')->name,

        ];
    }
}
