<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Admin\Vendor;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class VendorDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name, true, $this->logo_url);
    }
}
