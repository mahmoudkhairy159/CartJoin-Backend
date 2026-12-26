<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Requests\Tenant;

use App\Support\ApiPagination;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

/** Pagination-only lists. The tenant and actor come exclusively from the tenant guard. */
class TenantPageRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function pageSize(): int
    {
        return ApiPagination::limit($this->validated('per_page'));
    }
}
