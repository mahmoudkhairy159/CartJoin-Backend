<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Marketplace;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceInterface;

abstract class CampaignPageRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function pageSize(): int
    {
        return min(50, (int) $this->validated('per_page', 15));
    }

    abstract protected function vendorId(): ?int;

    protected function failedValidation(Validator $validator): void
    {
        $store = $this->container->make(TenantContextInterface::class)->id() ?? abort(404);
        if ($this->route('id') !== null) {
            $this->container->make(FlashSaleMarketplaceInterface::class)
                ->assertCampaignVisible($store, (int) $this->route('id'), $this->vendorId());
        }

        parent::failedValidation($validator);
    }
}
