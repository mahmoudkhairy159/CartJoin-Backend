<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant;

final class DiscoveryCatalogRequest extends DiscoveryWorkspaceRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'search' => ['nullable', 'string']];
    }
}
