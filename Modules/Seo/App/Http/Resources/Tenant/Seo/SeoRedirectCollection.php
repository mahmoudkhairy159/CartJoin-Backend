<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Resources\Tenant\Seo;

use Illuminate\Http\Resources\Json\ResourceCollection;

class SeoRedirectCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => SeoRedirectResource::collection($this->collection),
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
