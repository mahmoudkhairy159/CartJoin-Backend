<?php

namespace Modules\Vehicle\App\resources\Admin\SpecialOption;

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
            'translations' => $this->getTranslationsArray(),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at'    => $this->created_at?->toISO8601String(),

            'updated_at'    => $this->updated_at?->toISO8601String(),
        ];
    }
}
