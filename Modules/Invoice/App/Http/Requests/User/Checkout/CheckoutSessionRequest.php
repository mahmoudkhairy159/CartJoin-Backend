<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\User\Checkout;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class CheckoutSessionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $repeat = $this->route('checkout') !== null;

        return [
            'purchase_cycle' => $repeat ? ['present', 'nullable', 'uuid'] : ['required', 'uuid'],
            'basket_version' => $repeat ? ['present', 'nullable', 'integer', 'min:1'] : ['required', 'integer', 'min:1'],
            'restart' => $repeat ? ['prohibited'] : ['sometimes', 'boolean'],
        ];
    }
}
