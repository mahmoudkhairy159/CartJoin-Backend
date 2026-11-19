<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Marketplace;

final class SubmitFlashSaleProposalRequest extends MarketplaceRequest
{
    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'integer', 'min:1'],
            'sale_price' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'stock_limit' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'per_buyer_limit' => ['nullable', 'integer', 'min:1', 'lte:stock_limit'],
            'max_markdown_per_unit' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'allow_stacking' => ['required', 'boolean'],
            'replaces_proposal_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
