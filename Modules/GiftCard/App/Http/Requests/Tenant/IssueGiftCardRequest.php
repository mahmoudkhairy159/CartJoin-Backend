<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class IssueGiftCardRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return ['amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'], 'currency_id' => ['required', 'integer', 'exists:currencies,id'], 'reason' => ['required', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'max:128'], 'owner_user_id' => ['nullable', 'required_without:recipient_email', 'integer', 'min:1'], 'recipient_email' => ['nullable', 'required_without:owner_user_id', 'email', 'max:255'], 'recipient_name' => ['nullable', 'string', 'max:255'], 'gift_message' => ['nullable', 'string', 'max:1000']];
    }
}
