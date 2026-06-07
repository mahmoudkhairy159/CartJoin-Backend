<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Admin\Country;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class CountryDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name);
    }
}
