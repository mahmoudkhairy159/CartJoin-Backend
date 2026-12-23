<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\User\Checkout;

use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class CheckoutRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'checkout_id' => ['sometimes', 'uuid'],
            'purchase_cycle' => ['sometimes', 'uuid'],
            'basket_version' => ['sometimes', 'integer', 'min:1'],
            'tender_revision' => ['sometimes', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'email' => ['nullable', 'email', 'max:255'],
            'shipping_method_id' => ['required', 'integer'],
            'wallet_hold_public_id' => ['sometimes', 'nullable', 'uuid'],
            'quoted_shipping_cost' => ['sometimes', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/'],
            'quote_revision' => ['sometimes', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'quoted_external_payment_due' => ['sometimes', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'shipping_address' => ['required', 'array'],
            'shipping_address.first_name' => ['required', 'string', 'max:100'],
            'shipping_address.last_name' => ['required', 'string', 'max:100'],
            'shipping_address.phone' => ['required', 'string', 'max:30', function ($attribute, $value, $fail): void {
                if (PhoneNormalizer::normalizePhone($value) === null) {
                    $fail('Please enter a valid phone number including its country code.');
                }
            }],
            'shipping_address.address_line_1' => ['required', 'string', 'max:255'],
            'shipping_address.address_line_2' => ['nullable', 'string', 'max:255'],
            'shipping_address.city' => ['required', 'string', 'max:100'],
            'shipping_address.state' => ['nullable', 'string', 'max:100'],
            'shipping_address.country' => ['required', 'string', 'max:2'],
            'shipping_address.postal_code' => ['nullable', 'string', 'max:20'],
            'billing_address' => ['nullable', 'array'],
            'billing_address.first_name' => ['required_with:billing_address', 'string', 'max:100'],
            'billing_address.last_name' => ['required_with:billing_address', 'string', 'max:100'],
            'billing_address.phone' => ['nullable', 'string', 'max:30'],
            'billing_address.address_line_1' => ['required_with:billing_address', 'string', 'max:255'],
            'billing_address.address_line_2' => ['nullable', 'string', 'max:255'],
            'billing_address.city' => ['required_with:billing_address', 'string', 'max:100'],
            'billing_address.state' => ['nullable', 'string', 'max:100'],
            'billing_address.country' => ['required_with:billing_address', 'string', 'max:2'],
            'billing_address.postal_code' => ['nullable', 'string', 'max:20'],
        ];
    }
}
