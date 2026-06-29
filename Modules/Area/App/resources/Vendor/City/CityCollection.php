<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Vendor\City;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CityCollection extends ResourceCollection
{
    public $collects = CityResource::class;
}
