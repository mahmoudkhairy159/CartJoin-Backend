<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class StoreOrderDraftRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'],
            'user_id' => ['required', 'integer', 'min:1'],
            'remind_buyer' => ['sometimes', 'boolean'],
            'tenant_id' => ['prohibited'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:variant_id,quantity'],
            'items.*.variant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ];
    }
}
