<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\User;

use App\Services\Tenancy\StorefrontTenantResolver;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

class StorefrontCurrencyRequest extends ListQueryRequest
{
    use ApiResponseTrait;

    private int $storeId;

    public function authorize(): bool
    {
        $tenantId = app(StorefrontTenantResolver::class)->resolve($this);
        if ($tenantId === null) {
            throw new HttpResponseException($this->errorResponse([], __('basemodule::app.not-found'), 404));
        }

        $this->storeId = $tenantId;

        return true;
    }

    public function rules(): array
    {
        return ['currency_id' => ['nullable', 'integer', 'min:0']];
    }

    public function storeId(): int
    {
        return $this->storeId;
    }

    public function currencyId(): int
    {
        return (int) $this->validated('currency_id', 0);
    }
}
