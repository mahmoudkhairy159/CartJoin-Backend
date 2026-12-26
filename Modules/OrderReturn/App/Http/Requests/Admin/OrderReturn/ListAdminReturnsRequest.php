<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Admin\OrderReturn;

use Modules\OrderReturn\App\Http\Requests\ReturnFiltersRequest;

final class ListAdminReturnsRequest extends ReturnFiltersRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tenantId' => ['nullable', 'integer', 'min:1'],
            'userId' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
