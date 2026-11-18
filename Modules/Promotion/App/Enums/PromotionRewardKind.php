<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Enums;

enum PromotionRewardKind: int
{
    use PromotionKindHelpers;

    case Percentage = 1;
    case Fixed = 2;
    case FreeShipping = 3;
    case Custom = 255;

    public function discountValue(array $payload): ?string
    {
        $value = match ($this) {
            self::Percentage => $payload['value'] ?? $payload['percent'] ?? null,
            self::Fixed => $payload['amount'] ?? $payload['value'] ?? null,
            default => null,
        };

        if (! is_scalar($value) || is_bool($value) || ! preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', (string) $value)) {
            return null;
        }
        $decimal = (string) $value;
        if (bccomp($decimal, '0', 2) <= 0 || ($this === self::Percentage && bccomp($decimal, '100', 2) > 0)) {
            return null;
        }

        return $decimal;
    }

    public static function fromWire(string $type): self
    {
        return match ($type) {
            'percentage', 'percentage_off' => self::Percentage,
            'fixed', 'fixed_off', 'fixed_amount_off' => self::Fixed,
            'free_shipping' => self::FreeShipping,
            default => self::Custom,
        };
    }
}
