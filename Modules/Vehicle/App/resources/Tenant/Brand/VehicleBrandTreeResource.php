<?php

namespace Modules\Vehicle\App\resources\Tenant\Brand;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleBrandTreeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'logo_white' => $this->logo_white_url,
            'logo_black' => $this->logo_black_url,
            'models' => $this->whenLoaded('models', function () {
                return $this->models->map(function ($model) {
                    return [
                        'id' => $model->id,
                        'title' => $model->title,
                        'types' => $model->relationLoaded('types') ? $model->types->map(function ($type) {
                            return [
                                'id' => $type->id,
                                'title' => $type->title,
                            ];
                        }) : null,
                    ];
                });
            }),
        ];
    }
}
