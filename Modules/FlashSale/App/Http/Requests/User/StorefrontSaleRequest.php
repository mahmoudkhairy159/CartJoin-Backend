<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Services\Tenancy\StorefrontTenantResolver;
use App\Support\FilterKeys;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

abstract class StorefrontSaleRequest extends BaseFormRequest
{
    private int $store;

    public function authorize(): bool
    {
        $this->store = $this->container->make(TenantContextInterface::class)->id()
            ?? $this->container->make(StorefrontTenantResolver::class)->resolve($this)
            ?? throw new NotFoundHttpException(headers: ['Cache-Control' => 'private, no-store']);

        return true;
    }

    public function validationData(): array
    {
        return FilterKeys::normalize($this->query());
    }

    public function rules(): array
    {
        return ['currency_id' => ['nullable', 'integer', 'min:0']];
    }

    public function storeId(): int
    {
        return $this->store;
    }

    public function currencyId(): int
    {
        return (int) $this->validated('currency_id', 0);
    }
}
