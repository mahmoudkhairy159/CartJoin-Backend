<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

final class AuditLogCollection extends ResourceCollection
{
    public $collects = AuditLogResource::class;

    public function toArray(Request $request): array
    {
        return [
            'data' => AuditLogResource::collection($this->collection),
            'pagination' => [
                'total' => method_exists($this->resource, 'total') ? $this->total() : $this->collection->count(),
                'per_page' => method_exists($this->resource, 'perPage') ? $this->perPage() : $this->collection->count(),
                'current_page' => method_exists($this->resource, 'currentPage') ? $this->currentPage() : 1,
                'last_page' => method_exists($this->resource, 'lastPage') ? $this->lastPage() : 1,
            ],
        ];
    }
}
