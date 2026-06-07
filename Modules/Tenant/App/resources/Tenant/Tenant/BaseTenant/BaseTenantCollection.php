<?php

namespace Modules\Tenant\App\resources\Tenant\Tenant\BaseTenant;

use Illuminate\Http\Resources\Json\ResourceCollection;

class BaseTenantCollection extends ResourceCollection
{
    /**
     * Transform the resource collection into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'data'          => BaseTenantResource::collection($this->collection),
            'pagination'    => [
                    'total'         => $this->total(),
                    'per_page'      => $this->perPage(),
                    'current_page'  => $this->currentPage(),
                    'last_page'     => $this->lastPage(),
                    'from'          => $this->firstItem(),
                    'to'            => $this->lastItem(),
            ],
        ];

    }
}
