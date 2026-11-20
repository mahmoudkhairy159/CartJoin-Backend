<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Cms\App\Support\ContentBlockPresentation;

class BaseContentBlockResource extends JsonResource
{
    public function toArray($request): array
    {
        $presentation = app(ContentBlockPresentation::class);

        return $presentation->publicPayload($this->resource, $presentation->snapshot($this->resource)) + [
            'revision' => $this->revision,
            'published_revision_id' => $this->published_revision_id,
            'published_revision' => $this->publishedRevision?->revision,
            'has_unpublished_changes' => (int) $this->revision !== (int) $this->publishedRevision?->revision,
            'product_ids' => $this->product_ids ?? [],
            'moderation_held_at' => $this->moderation_held_at?->toISO8601String(),
            'moderation_reason' => $this->moderation_reason,
        ];
    }
}
