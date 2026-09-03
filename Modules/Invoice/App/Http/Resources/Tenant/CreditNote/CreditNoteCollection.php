<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\Tenant\CreditNote;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CreditNoteCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => BaseCreditNoteResource::collection($this->collection),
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
