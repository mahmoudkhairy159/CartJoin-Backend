<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class IssueGiftCardRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return ['amount' => ['required', 'decimal:0,2', 'gt:0'], 'currency_id' => ['required', 'integer', 'exists:currencies,id'], 'reason' => ['required', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'max:128'], 'recipient_email' => ['nullable', 'email', 'max:255'], 'recipient_name' => ['nullable', 'string', 'max:255'], 'gift_message' => ['nullable', 'string', 'max:1000']];
    }
}
