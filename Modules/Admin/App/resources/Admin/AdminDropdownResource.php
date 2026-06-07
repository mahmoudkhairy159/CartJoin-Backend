<?php

declare(strict_types=1);

namespace Modules\Admin\App\resources\Admin;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name, true, $this->image_url);
    }
}
