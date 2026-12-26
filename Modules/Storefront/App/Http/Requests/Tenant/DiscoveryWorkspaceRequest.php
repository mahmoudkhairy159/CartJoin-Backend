<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\Storefront\App\Http\Requests\Discovery\DiscoveryPageRequest;

class DiscoveryWorkspaceRequest extends DiscoveryPageRequest
{
    public function authorize(): bool
    {
        abort_if(app(TenantContextInterface::class)->id() === null, 404);

        return true;
    }
}
