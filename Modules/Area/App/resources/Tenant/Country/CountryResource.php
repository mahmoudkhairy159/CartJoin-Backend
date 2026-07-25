<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Tenant\Country;

use Illuminate\Http\Resources\Json\JsonResource;

class CountryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'phone_code' => $this->phone_code,
            'name' => $this->name,
        ];
    }
}
