<?php

namespace Modules\Vehicle\App\resources\Admin\VehicleModel;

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
            'status' => $this->status,
            'order' => $this->order,
            'country' => [
                'id' => $this->country_id,
                'name' => $this->country->name ?? '',
            ],
            'brand' => [
                'id' => $this->vehicle_brand_id,
                'name' => $this->brand->title ?? '',
            ],
            'types_count' => $this->types_count,
            'translations' => $this->getTranslationsArray(),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at'    => $this->created_at?->toISO8601String(),

            'updated_at'    => $this->updated_at?->toISO8601String(),
        ];
    }
}
