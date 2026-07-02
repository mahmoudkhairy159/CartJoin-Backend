<?php

declare(strict_types=1);

namespace Modules\Tax\App\resources\Vendor\Tax;

use Illuminate\Http\Resources\Json\JsonResource;

class TaxResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'rate' => (string) $this->rate,
            'country_name' => $this->whenLoaded('country', function () {
                return $this->country?->name;
            }),
        ];
    }
}
