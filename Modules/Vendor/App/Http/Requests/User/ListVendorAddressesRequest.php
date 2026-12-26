<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\User;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Vendor\App\Enums\VendorAddressType;

final class ListVendorAddressesRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'vendor_id' => ['required', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'integer', Rule::enum(VendorAddressType::class)],
        ];
    }
}
