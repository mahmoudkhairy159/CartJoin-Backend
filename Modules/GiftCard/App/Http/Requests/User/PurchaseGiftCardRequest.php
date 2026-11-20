<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\User;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;
use Modules\GiftCard\App\Services\GiftCardPurchaseService;

final class PurchaseGiftCardRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return [
            'offer_id' => ['required', 'uuid'],
            'recipient_email' => ['required', 'email:rfc', 'max:254'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'gift_message' => ['nullable', 'string', 'max:500'],
            'deliver_at' => ['nullable', 'date', 'before_or_equal:'.now()->addDays(90)->toIso8601String()],
            'billing_address_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', 'in:'.implode(',', GiftCardPurchaseService::PROVIDERS)],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }
}
