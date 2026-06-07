<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\resources\Admin\SpecialOption;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class SpecialOptionDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->title, true, $this->image_url);
    }
}
