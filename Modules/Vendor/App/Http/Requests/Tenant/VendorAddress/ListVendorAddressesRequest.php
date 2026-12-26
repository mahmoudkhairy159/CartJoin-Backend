<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Tenant\VendorAddress;

use Modules\Vendor\App\Http\Requests\VendorAddressListRequest;

final class ListVendorAddressesRequest extends VendorAddressListRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('vendorId'),
        ];
    }
}
