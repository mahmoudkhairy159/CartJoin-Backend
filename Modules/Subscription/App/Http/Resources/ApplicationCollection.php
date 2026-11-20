<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Resources;

use App\Support\ApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

final class ApplicationCollection extends ResourceCollection
{
    public function toArray(Request $request): array
    {
        return ['data' => ApplicationResource::collection($this->collection), 'pagination' => ApiPagination::metadata($this->resource)];
    }
}
