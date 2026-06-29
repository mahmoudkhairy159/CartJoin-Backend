<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Vendor\Country;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CountryCollection extends ResourceCollection
{
    public $collects = CountryResource::class;
}
