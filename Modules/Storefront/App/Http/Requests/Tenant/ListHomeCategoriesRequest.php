<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListHomeCategoriesRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'search' => ['nullable', 'string']];
    }

    public function authorize(): bool
    {
        abort_if(app(TenantContextInterface::class)->id() === null, 404);

        return true;
    }
}
