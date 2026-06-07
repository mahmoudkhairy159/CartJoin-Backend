<?php

namespace Modules\Vehicle\App\resources\Driver\Vehicle;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleBrandTreeWithResource extends JsonResource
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
                return $this->models
                    ->filter(function ($model) {
                        return $model->relationLoaded('officials') && $model->officials->isNotEmpty();
                    })
                    ->map(function ($model) {
                        return [
                            'id' => $model->id,
                            'title' => $model->title,

                            'officials' => $model->relationLoaded('officials')
                            ? $model->officials->map(function ($official) {

                                return [
                                    'id' => $official->id,
                                    'year' => $official->year,
                                    'base_image' => $official->base_image_url,

                                    'current_price' => $official->relationLoaded('currentPrice') && $official->currentPrice
                                        ? [
                                            'id' => $official->currentPrice->id,
                                            'price' => $official->currentPrice->price,
                                            'applied_from' => $official->currentPrice->applied_from,
                                        ]
                                        : null,

                                    'type' => optional($official->vehicleModelType, function ($type) {
                                        return [
                                            'id' => $type->id,
                                            'title' => $type->title,
                                        ];
                                    }),

                                    'country' => optional($official->country, function ($country) {
                                        return [
                                            'id' => $country->id,
                                            'name' => $country->name,
                                        ];
                                    }),
                                ];

                            }) : null,
                        ];
                    });
            }),
        ];
    }
}
