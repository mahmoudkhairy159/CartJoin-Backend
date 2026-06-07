<?php

namespace Modules\Vehicle\App\resources\Api\Vehicle;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleModelResource extends JsonResource
{
    public function toArray($request)
    {
        $model = $this->resource['model'] ?? null;
        $years = $this->resource['years'] ?? [];
        $startPrice = $this->resource['start_price'] ?? null;

        return [
            'id' => $model ? $model->id : null,
            'title' => $model ? $model->title : null,
            // 'types' => $model ? $model->types->map(function ($type) {
            //     return [
            //         'id' => $type->id,
            //         'title' => $type->title,
            //     ];
            // }) : [],
            'brand' => [
                'id' => $model ? $model->vehicle_brand_id : null,
                'title' => $model ? $model->brand->title : null,
                'logo_white' => $model ? $model->brand->logo_white_url : null,
                'logo_black' => $model ? $model->brand->logo_black_url : null,
            ],
            'years' => $years instanceof \Illuminate\Support\Collection ? $years->values() : (array) $years,
            'starts_from' => $startPrice,
            'base_image_url' => $model ? ($model->base_image_url) : null,
        ];
    }
}
