<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Vendor\CommissionAdjustment;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CommissionAdjustmentCollection extends ResourceCollection
{
    public $collects = CommissionAdjustmentResource::class;

    /**
     * Wrap rows with the `meta.pagination` block the dashboards' list
     * scaffolding consumes (`ApiClient::normalizeData` reads `meta` when
     * `pagination` is absent). The tenant-side collection already shipped
     * this shape; the vendor surface was returning bare `data`, which left
     * the embedded adjustments table stuck on its loading skeleton.
     */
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
