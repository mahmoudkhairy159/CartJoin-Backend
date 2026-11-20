<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class AdjustGiftCardRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return ['amount' => ['required', 'decimal:0,2', 'not_in:0,0.00', 'between:-99999999.99,99999999.99'], 'reason' => ['required', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'max:128']];
    }
}
