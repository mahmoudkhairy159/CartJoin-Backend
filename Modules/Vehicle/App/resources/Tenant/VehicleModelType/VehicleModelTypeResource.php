<?php

namespace Modules\Vehicle\App\resources\Tenant\VehicleModelType;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleModelTypeResource extends JsonResource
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
            'status' => $this->status,
            'order' => $this->order,
            'model' => [
                'id' => $this->vehicle_model_id,
                'name' => $this->model->title ?? '',
            ],
            'brand' => [
                'id' => $this->vehicle_brand_id,
                'name' => $this->brand->title ?? '',
            ],
        ];
    }
}
