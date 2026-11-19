<?php

declare(strict_types=1);

namespace Modules\Coupon\App\resources\Tenant\Coupon;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CouponBatchCollection extends ResourceCollection
{
    public $collects = CouponBatchResource::class;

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
