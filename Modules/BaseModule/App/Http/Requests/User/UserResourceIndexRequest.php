<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Requests\User;

use Modules\BaseModule\App\Http\Requests\ResourceIndexRequest;

final class UserResourceIndexRequest extends ResourceIndexRequest
{
    protected const CONTEXT_KEYS = ['tenantId', 'userId', 'customerTenantId'];
}
