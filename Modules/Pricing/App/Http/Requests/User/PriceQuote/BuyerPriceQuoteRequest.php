<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Requests\User\PriceQuote;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class BuyerPriceQuoteRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = array_fill_keys([
            'tenant_id', 'user_id', 'buyer_id', 'user_group_id', 'group_id',
            'audience', 'audience_type', 'vendor_id', 'payable_currency', 'payable_currency_id',
        ], ['prohibited']);

        if ($this->isMethod('POST')) {
            $rules['variant_ids'] = ['required', 'array', 'list', 'min:1', 'max:50'];
            $rules['variant_ids.*'] = ['required', 'integer', 'min:1', 'distinct'];
        } else {
            $rules['mode'] = ['sometimes', 'string', 'in:cart,display'];
        }

        if ($this->isMethod('POST') || $this->input('mode') === 'display') {
            $rules['quantity'] = ['sometimes', 'integer', 'between:1,1000'];
            $rules['currency_id'] = ['nullable', 'integer', 'min:1'];
        }

        return $rules;
    }

    public function displayCurrencyId(): ?int
    {
        $id = $this->validated('currency_id');

        return $id === null ? null : (int) $id;
    }
}
