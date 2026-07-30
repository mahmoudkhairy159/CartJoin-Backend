<?php

declare(strict_types=1);

namespace Modules\Brand\App\resources\User\Brand;

use Modules\Brand\App\resources\BaseBrandResource;

class BrandResource extends BaseBrandResource
{
    /**
     * Transform the resource into an array.
     *
     * User (storefront) surface has no extras beyond the shared base fields.
     */
    public function toArray($request): array
    {
        return $this->baseFields();
    }
}
