<?php

declare(strict_types=1);

namespace Modules\Banner\App\resources\User\Banner;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Non-paginated collection — the storefront endpoint returns a fixed
 * placement slice, not a paginator.
 */
class BannerCollection extends ResourceCollection
{
    public function toArray($request): array|Arrayable|\JsonSerializable
    {
        return [
            'data' => BannerResource::collection($this->collection),
        ];
    }
}
