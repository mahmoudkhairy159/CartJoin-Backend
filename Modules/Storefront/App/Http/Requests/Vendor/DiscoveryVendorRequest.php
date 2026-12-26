<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\Storefront\App\Contracts\DiscoveryServiceInterface;
use Modules\Storefront\App\Http\Requests\Discovery\DiscoveryPageRequest;

final class DiscoveryVendorRequest extends DiscoveryPageRequest
{
    protected function failedValidation(Validator $validator): void
    {
        // A revoked workspace must still be invisible, even with invalid paging.
        app(DiscoveryServiceInterface::class)->assertApprovedVendor(
            app(TenantContextInterface::class)->id() ?? abort(404),
            (int) ($this->user('vendor-api')?->vendor_id ?? abort(404)),
        );

        parent::failedValidation($validator);
    }
}
