<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Requests;

use App\Support\ApiPagination;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

class GeoPageRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return array_intersect_key(parent::rules(), ['page' => true, 'per_page' => true]);
    }

    public function perPage(?int $default = null): int
    {
        return ApiPagination::limit($this->validated('per_page'), $default ?? (int) config('app.pagination.per_page', 15));
    }
}
