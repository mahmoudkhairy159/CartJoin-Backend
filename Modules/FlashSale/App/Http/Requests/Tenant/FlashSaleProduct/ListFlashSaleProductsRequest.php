<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;

final class ListFlashSaleProductsRequest extends ListQueryRequest
{
    public function authorize(): bool
    {
        $sale = app(FlashSaleServiceInterface::class)->findOneById((int) $this->route('flashSaleId'));
        abort_unless((int) $sale->tenant_id === app(TenantContextInterface::class)->id(), 404);

        return true;
    }

    public function validationData(): array
    {
        $data = parent::validationData();
        if (is_string($data['isActive'] ?? null)) {
            $value = $data['isActive'];
            $data['isActive'] = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value;
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['nullable', 'string'],
            ...$this->idRules('variantId'),
            'isActive' => ['nullable', 'boolean'],
        ];
    }
}
