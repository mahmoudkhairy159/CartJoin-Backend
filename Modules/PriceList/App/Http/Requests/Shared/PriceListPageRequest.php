<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Shared;

use App\Support\ApiPagination;

abstract class PriceListPageRequest extends PriceListReadRequest
{
    protected const DEFAULT_SIZE = ApiPagination::DEFAULT_SIZE;

    public function rules(): array
    {
        return array_intersect_key(parent::rules(), ['page' => true, 'per_page' => true]);
    }

    public function perPage(): int
    {
        return ApiPagination::limit($this->validated('per_page'), static::DEFAULT_SIZE);
    }
}
