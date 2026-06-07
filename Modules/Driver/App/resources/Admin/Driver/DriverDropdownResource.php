<?php

declare(strict_types=1);

namespace Modules\Driver\App\resources\Admin\Driver;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class DriverDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        
        return array_merge(
            $this->adminDropdownFields($this->name, true, $this->image_url),
            [
                'phone' => $this->phone,
            ]
        );
    }
}
