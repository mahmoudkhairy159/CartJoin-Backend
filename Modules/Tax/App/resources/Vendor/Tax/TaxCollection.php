<?php

declare(strict_types=1);

namespace Modules\Tax\App\resources\Vendor\Tax;

use Illuminate\Http\Resources\Json\ResourceCollection;

class TaxCollection extends ResourceCollection
{
    public $collects = TaxResource::class;
}
