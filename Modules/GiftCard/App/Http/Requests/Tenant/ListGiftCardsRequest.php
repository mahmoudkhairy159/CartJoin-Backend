<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Tenant;

use App\Support\ListDateRange;
use Closure;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use ValueError;

final class ListGiftCardsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('currencyId', 'purchaserUserId', 'ownerUserId', 'orderId'),
            ...$this->amountRules(),
            ...ListDateRange::rules(),
            'status' => ['bail', 'nullable', 'string', $this->enumKey(GiftCardStatus::class)],
            'type' => ['bail', 'nullable', 'string', $this->enumKey(GiftCardType::class)],
        ];
    }

    private function enumKey(string $enum): Closure
    {
        return static function (string $attribute, string $value, Closure $fail) use ($enum): void {
            try {
                $enum::fromKey($value);
            } catch (ValueError) {
                $fail(__('validation.in', ['attribute' => $attribute]));
            }
        };
    }
}
