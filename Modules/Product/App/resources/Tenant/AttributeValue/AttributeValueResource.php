<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Tenant\AttributeValue;

use Illuminate\Http\Resources\Json\JsonResource;

class AttributeValueResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'attribute_id' => $this->attribute_id,
            'label' => $this->label,
            'value' => $this->value,
            'translations' => $this->getTranslationsArray(),
            'color_hex' => $this->color_hex,
            'sort_order' => $this->sort_order,
        ];
    }
}
