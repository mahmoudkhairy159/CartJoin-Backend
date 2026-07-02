<?php

declare(strict_types=1);

namespace Modules\Tax\App\resources\Tenant\Tax;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name);
    }
}
