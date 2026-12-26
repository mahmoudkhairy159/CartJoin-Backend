<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

abstract class PublishedProductRequest extends ListQueryRequest
{
    use ApiResponseTrait;

    private int $storeId;

    public function authorize(): bool
    {
        $this->storeId = app(TenantContextInterface::class)->id()
            ?? throw new HttpResponseException($this->errorResponse([], __('product::app.products.not-found'), 404));

        return true;
    }

    public function storeId(): int
    {
        return $this->storeId;
    }

    public function rules(): array
    {
        return ['currency_id' => ['nullable', 'integer', 'min:0']];
    }
}
