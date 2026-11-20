<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Operations;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class StartGiftCardRunRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'tenantId' => $this->route('gift_card_surface') === 'admin-api'
                ? ['required', 'integer', 'exists:tenants,id'] : ['prohibited'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }
}
