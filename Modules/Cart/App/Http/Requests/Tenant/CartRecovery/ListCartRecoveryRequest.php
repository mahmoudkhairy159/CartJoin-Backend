<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Requests\Tenant\CartRecovery;

use App\Support\ApiPagination;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantPageRequest;

final class ListCartRecoveryRequest extends TenantPageRequest
{
    public function pageSize(): int
    {
        return ApiPagination::limit($this->validated('per_page'), 20);
    }
}
