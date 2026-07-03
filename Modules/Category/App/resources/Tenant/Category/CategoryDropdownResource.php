<?php

declare(strict_types=1);

namespace Modules\Category\App\resources\Tenant\Category;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name, true, $this->image_url);
    }
}
