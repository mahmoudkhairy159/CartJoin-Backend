<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Resources\Shared;

use Illuminate\Http\Resources\Json\JsonResource;

/** The service constructs an allowlisted operator view, without buyer/file secrets. */
final class PackingManifestResource extends JsonResource
{
    public function toArray($request): array
    {
        return $this->resource;
    }
}
