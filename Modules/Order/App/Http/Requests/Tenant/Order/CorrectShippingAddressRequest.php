<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class CorrectShippingAddressRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'command_id' => ['required', 'uuid'],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:1000'],
            'address' => ['required', 'array:first_name,last_name,phone,address_line_1,address_line_2,city,state,country,postal_code'],
            'address.first_name' => ['required', 'string', 'max:100'],
            'address.last_name' => ['required', 'string', 'max:100'],
            'address.phone' => ['bail', 'required', 'string', 'max:30', function ($attribute, $value, $fail): void {
                if (PhoneNormalizer::normalizePhone($value) === null) {
                    $fail(__('order::amendments.address-phone-invalid'));
                }
            }],
            'address.address_line_1' => ['required', 'string', 'max:255'],
            'address.address_line_2' => ['nullable', 'string', 'max:255'],
            'address.city' => ['required', 'string', 'max:100'],
            'address.state' => ['nullable', 'string', 'max:100'],
            'address.country' => ['required', 'regex:/^[A-Za-z]{2}$/'],
            'address.postal_code' => ['nullable', 'string', 'max:20'],
        ];
    }
}
