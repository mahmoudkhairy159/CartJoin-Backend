<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseContentBlockResource extends JsonResource
{
    public function toArray($request): array
    {
        // Storefront card contract (matches StorefrontCompositionService):
        // `title` = first line of the content, `body` = the rest. Blocks are
        // seeded as "Title\nBody"; no line break → all body.
        $content = $this->content;
        $split = $content === null ? [null, null] : explode("\n", $content, 2);

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'key' => $this->key,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'is_active' => $this->is_active,

            // Current-locale value, resolved by astrotomic (REQ-043-002).
            'content' => $content,
            'title' => $split[0],
            'body' => $split[1],

            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
