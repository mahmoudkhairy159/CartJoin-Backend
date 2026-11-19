<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\User\Checkout;

final class QuoteOrderDraftRequest extends CheckoutRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'shipping_method_id' => ['sometimes', 'required', 'integer', 'min:1']];
    }
}
