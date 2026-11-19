<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\User\Checkout;

final class ConfirmOrderDraftRequest extends CheckoutRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'quote_revision' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/']];
    }
}
