<?php

namespace Modules\Vehicle\App\resources\Driver\Brand;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleBrandResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'slug' => $this->slug,
            'logo_white' => $this->logo_white_url,
            'logo_black' => $this->logo_black_url,
            'country' => [
                'id' => $this->country_id,
                'name' => $this->country->name ?? '',
            ],
        ];
    }
}
