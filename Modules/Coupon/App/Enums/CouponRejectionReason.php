<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Enums;

/**
 * Machine-readable reason a coupon did not apply.
 *
 * Per spec 042 Clarifications, the resolver never returns a generic
 * "not applicable" — the storefront must be able to tell the customer
 * exactly why their code was refused.
 *
 * The ordering of the cases mirrors the evaluation order in
 * CouponPriceResolver::resolveForCart(), which is also the order documented
 * in documentation/modules/coupon.md's "Eligibility Checks" list.
 */
enum CouponRejectionReason: string
{
    case NOT_FOUND = 'not_found';
    case INACTIVE = 'inactive';
    case NOT_STARTED = 'not_started';
    case EXPIRED = 'expired';
    case USAGE_LIMIT_REACHED = 'usage_limit_reached';
    case PER_USER_LIMIT_REACHED = 'per_user_limit_reached';
    case BELOW_MINIMUM_ORDER = 'below_minimum_order';
    case CURRENCY_MISMATCH = 'currency_mismatch';
    case PRODUCT_NOT_ELIGIBLE = 'product_not_eligible';
    case FIRST_ORDER_ONLY = 'first_order_only';
    case NOT_STACKABLE = 'not_stackable';
    case ZERO_DISCOUNT = 'zero_discount';

    public function label(): string
    {
        return __('coupon::app.coupons.reason.'.$this->value);
    }

    /**
     * Get all enum values as an array.
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Get all enum cases as [name => value] pairs.
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        return in_array((string) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return self::getValues();
    }

    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
    }
}
