<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests;

use App\Support\ApiPagination;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

abstract class VendorListRequest extends ListQueryRequest
{
    public function perPage(): int
    {
        return ApiPagination::limit($this->validated('per_page'), (int) config('app.pagination.per_page', ApiPagination::DEFAULT_SIZE));
    }
}
