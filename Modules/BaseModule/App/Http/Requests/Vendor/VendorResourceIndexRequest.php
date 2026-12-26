<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Requests\Vendor;

use Modules\BaseModule\App\Http\Requests\ResourceIndexRequest;

final class VendorResourceIndexRequest extends ResourceIndexRequest
{
    protected const CONTEXT_KEYS = ['tenantId', 'vendorId', 'staffBranchIds'];
}
