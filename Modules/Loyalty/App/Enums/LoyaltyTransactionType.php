<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Enums;

enum LoyaltyTransactionType: int
{
    case PURCHASE_EARN = 1;
    case FIRST_ORDER_BONUS = 2;
    case REFERRAL_BONUS = 3;
    case BIRTHDAY_BONUS = 4;
    case REVIEW_BONUS = 5;
    case CAMPAIGN_BONUS = 6;
    case MANUAL_CREDIT = 7;
    case MANUAL_DEBIT = 8;
    case REDEMPTION_DEBIT = 9;
    case REDEMPTION_RESTORE = 10;
    case EARN_REVERSAL = 11;
    case EXPIRY_DEBIT = 12;
    case TIER_ADJUSTMENT = 13;
    case MIGRATION_CREDIT = 14;
    case MIGRATION_DEBIT = 15;

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function toArray(): array
    {
        return array_combine(self::getNames(), self::getValues());
    }

    public static function isValidValue(int $value): bool
    {
        return self::tryFrom($value) !== null;
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function fromKey(int|string $key): self
    {
        if (is_int($key) || ctype_digit((string) $key)) {
            return self::from((int) $key);
        }
        $name = strtoupper(str_replace(['-', ' '], '_', $key));
        foreach (self::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }
        throw new \ValueError("Invalid enum key [{$key}].");
    }

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function label(): string
    {
        return str($this->name)->replace('_', ' ')->title()->toString();
    }

    /**
     * Whether this entry credits (positive) the account balance.
     */
    public function isCredit(): bool
    {
        return in_array($this, [
            self::PURCHASE_EARN,
            self::FIRST_ORDER_BONUS,
            self::REFERRAL_BONUS,
            self::BIRTHDAY_BONUS,
            self::REVIEW_BONUS,
            self::CAMPAIGN_BONUS,
            self::MANUAL_CREDIT,
            self::REDEMPTION_RESTORE,
            self::TIER_ADJUSTMENT,
            self::MIGRATION_CREDIT,
        ], true);
    }
}
