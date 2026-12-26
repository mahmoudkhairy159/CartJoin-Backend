<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\ResourceIndexRequest;

final class TenantResourceIndexRequest extends ResourceIndexRequest
{
    protected const CONTEXT_KEYS = ['tenantId', 'customerTenantId', 'staffBranchIds'];
}
