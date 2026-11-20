<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Operations;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class GiftCardOperationsQuery extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return [
            'tenantId' => $this->route('gift_card_surface') === 'admin-api'
                ? ['nullable', 'integer', 'exists:tenants,id'] : ['prohibited'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'status' => ['sometimes', 'string', 'in:open,acknowledged,investigating,resolved,dismissed'],
            'severity' => ['sometimes', 'string', 'in:low,medium,high'],
            'rule' => ['sometimes', 'string', 'regex:/^[a-z_]{1,90}$/D'],
        ];
    }
}
