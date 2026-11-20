<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use Modules\GiftCard\App\Http\Requests\BaseGiftCardRequest;

final class UpdateGiftCardPolicyRequest extends BaseGiftCardRequest
{
    public function rules(): array
    {
        return ['denominations' => ['sometimes', 'nullable', 'array', 'max:20'], 'denominations.*' => ['required', 'decimal:0,2', 'gt:0'], 'minimum_amount' => ['sometimes', 'decimal:0,2', 'gt:0', 'max:99999999.99'], 'maximum_amount' => ['sometimes', 'decimal:0,2', 'gt:0', 'max:99999999.99'], 'approval_threshold' => ['sometimes', 'nullable', 'decimal:0,2', 'gt:0', 'max:99999999.99'], 'expiry_days' => ['nullable', 'integer', 'min:1'], 'purchase_refundable' => ['sometimes', 'integer', 'in:0,1'], 'stacking_enabled' => ['sometimes', 'integer', 'in:0,1'], 'notify_on_issue' => ['sometimes', 'integer', 'in:0,1'], 'notify_on_redemption' => ['sometimes', 'integer', 'in:0,1'], 'notify_before_expiry' => ['sometimes', 'integer', 'in:0,1'], 'maximum_cards_per_order' => ['sometimes', 'integer', 'between:1,20'], 'reservation_ttl_minutes' => ['sometimes', 'integer', 'between:5,1440'], 'status' => ['sometimes', 'in:1,2,active,inactive']];
    }
}
