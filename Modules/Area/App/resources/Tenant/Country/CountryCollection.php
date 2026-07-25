<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Tenant\Country;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CountryCollection extends ResourceCollection
{
    public $collects = CountryResource::class;

    /**
     * Transform the resource collection into an array.
     *
     * Every read surface (Tenant/Vendor/User) returns the same
     * {data, pagination} envelope so clients can share a single parser.
     */
    public function toArray($request): array
    {
        return [
            'data' => $this->collection,
            'pagination' => [
                'total' => $this->total(),
                'per_page' => $this->perPage(),
                'current_page' => $this->currentPage(),
                'last_page' => $this->lastPage(),
                'from' => $this->firstItem(),
                'to' => $this->lastItem(),
            ],
        ];
    }
}
