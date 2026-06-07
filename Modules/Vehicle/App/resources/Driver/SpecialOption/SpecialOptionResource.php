<?php

namespace Modules\Vehicle\App\resources\Driver\SpecialOption;

use Illuminate\Http\Resources\Json\JsonResource;

class SpecialOptionResource extends JsonResource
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
            'status' => $this->status,
            'image_url' => $this->image_url,
        ];
    }
}
