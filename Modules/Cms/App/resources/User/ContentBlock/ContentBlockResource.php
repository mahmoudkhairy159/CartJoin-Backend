<?php

declare(strict_types=1);

namespace Modules\Cms\App\resources\User\ContentBlock;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Cms\App\Support\ContentBlockPresentation;

/**
 * Public storefront view — serialises only the locale the guest asked for,
 * without the full per-locale translations bundle.
 */
class ContentBlockResource extends JsonResource
{
    public function toArray($request): array
    {
        return app(ContentBlockPresentation::class)->publicPayload($this->resource);
    }
}
