<?php

declare(strict_types=1);

namespace Modules\Search\App\resources\Tenant\SearchQueryLog;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SearchQueryLogResource extends JsonResource
{
    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'query' => $this->query,
            'result_count' => $this->result_count,
            'filters' => $this->filters_json,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
