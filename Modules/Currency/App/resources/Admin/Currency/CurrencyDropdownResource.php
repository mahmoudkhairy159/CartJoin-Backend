<?php

declare(strict_types=1);

namespace Modules\Currency\App\resources\Admin\Currency;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class CurrencyDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        // name resolves the translated display name; currency has no image asset.
        return $this->adminDropdownFields($this->name ?: $this->code, false);
    }
}
