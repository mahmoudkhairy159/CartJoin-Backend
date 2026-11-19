<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Marketplace;

final class DecideFlashSaleProposalRequest extends MarketplaceRequest
{
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'reason' => [$this->routeIs('tenant-api.flash-sales.proposals.reject') ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }
}
