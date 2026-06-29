<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Vendor\State;

use Illuminate\Http\Resources\Json\ResourceCollection;

class StateCollection extends ResourceCollection
{
    public $collects = StateResource::class;
}
