<?php

declare(strict_types=1);

namespace Modules\User\App\resources\Admin\User;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class UserDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name, true, $this->image_url);
    }
}
