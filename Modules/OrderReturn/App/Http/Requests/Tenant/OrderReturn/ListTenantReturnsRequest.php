<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Modules\OrderReturn\App\Http\Requests\ReturnFiltersRequest;

final class ListTenantReturnsRequest extends ReturnFiltersRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'userId' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
