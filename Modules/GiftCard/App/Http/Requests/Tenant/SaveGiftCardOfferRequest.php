<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class SaveGiftCardOfferRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'currency_id' => ['required', 'integer', 'min:1', 'exists:currencies,id'],
            'status' => ['required', 'integer', 'in:1,2'],
        ];
    }
}
