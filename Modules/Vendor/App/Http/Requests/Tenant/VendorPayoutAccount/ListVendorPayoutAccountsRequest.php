<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Tenant\VendorPayoutAccount;

use Modules\Vendor\App\Http\Requests\VendorPayoutAccountListRequest;

final class ListVendorPayoutAccountsRequest extends VendorPayoutAccountListRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('vendorId'),
        ];
    }
}
