<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Tenant\CommissionRule;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CommissionRuleCollection extends ResourceCollection
{
    public $collects = CommissionRuleResource::class;

    public function toArray($request): array
    {
        return [
            'data' => $this->collection,
            'meta' => [
                'current_page' => $this->currentPage(),
                'last_page' => $this->lastPage(),
                'per_page' => $this->perPage(),
                'total' => $this->total(),
            ],
        ];
    }
}
