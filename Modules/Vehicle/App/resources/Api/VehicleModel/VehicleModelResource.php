<?php

namespace Modules\Vehicle\App\resources\Api\VehicleModel;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleModelResource extends JsonResource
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
            'base_image_url' => $this->base_image_url,
            'images' => $this->whenLoaded('images', function () {
                return $this->images->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'image_url' => $image->image_url,
                    ];
                });
            }),
            'country' => $this->whenLoaded('country', function () {
                return [
                    'id' => $this->country_id,
                    'name' => $this->country->name ?? '',
                ];
            }),
            'brand' => $this->whenLoaded('brand', function () {
                return [
                    'id' => $this->vehicle_brand_id,
                    'name' => $this->brand->title ?? '',
                ];
            }),
        ];
    }
}
