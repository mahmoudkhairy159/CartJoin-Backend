<?php

namespace Modules\Vehicle\App\resources\Tenant\Brand;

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
            'order' => $this->order,
            'logo_white' => $this->logo_white_url,
            'logo_black' => $this->logo_black_url,
            'status' => $this->status,
            'country' => [
                'id' => $this->country_id,
                'name' => $this->country->name ?? '',
            ],
            'models_count' => $this->models_count,
             
        ];
    }
}
