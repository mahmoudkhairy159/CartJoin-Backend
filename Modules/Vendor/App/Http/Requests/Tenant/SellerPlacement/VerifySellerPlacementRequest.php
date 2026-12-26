<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Tenant\SellerPlacement;

use Illuminate\Foundation\Http\FormRequest;

final class VerifySellerPlacementRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'payment_reference' => ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,127}$/'],
        ];
    }

    public function paymentReference(): string
    {
        return $this->validated('payment_reference');
    }
}
