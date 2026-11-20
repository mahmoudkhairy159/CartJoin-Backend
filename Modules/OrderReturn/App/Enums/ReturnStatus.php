<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Enums;

enum ReturnStatus: int
{
    case PENDING = 1;
    case APPROVED = 2;
    case REJECTED = 3;
    case RECEIVED = 4;
    case RESTOCKED = 5;
    case REFUNDED = 6;
    case EXCHANGED = 7;
    case CANCELLED = 8;
    case EXPIRED = 9;

    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('orderreturn::app.return-status.pending'),
            self::APPROVED => __('orderreturn::app.return-status.approved'),
            self::REJECTED => __('orderreturn::app.return-status.rejected'),
            self::RECEIVED => __('orderreturn::app.return-status.received'),
            self::RESTOCKED => __('orderreturn::app.return-status.restocked'),
            self::REFUNDED => __('orderreturn::app.return-status.refunded'),
            self::EXCHANGED => __('orderreturn::app.return-status.exchanged'),
            self::CANCELLED => __('orderreturn::app.return-status.cancelled'),
            self::EXPIRED => __('orderreturn::app.return-status.expired'),
        };
    }

    /**
     * The single declarative transition table (REQ-053-002).
     *
     * `received → refunded` exists for the write-off case: when nothing in a
     * received return qualifies for restocking (all lines damaged, unusable,
     * or explicitly not restockable), there is no restocked state to pass
     * through, and without this edge such a return could never be refunded.
     *
     * @return array<int, list<self>>
     */
    public static function transitions(): array
    {
        return [
            self::PENDING->value => [self::APPROVED, self::REJECTED, self::CANCELLED, self::EXPIRED],
            self::APPROVED->value => [self::RECEIVED, self::CANCELLED, self::EXPIRED],
            self::RECEIVED->value => [self::RESTOCKED, self::REFUNDED, self::EXCHANGED],
            self::RESTOCKED->value => [self::REFUNDED, self::EXCHANGED],
            self::REJECTED->value => [],
            self::REFUNDED->value => [],
            self::EXCHANGED->value => [],
            self::CANCELLED->value => [],
            self::EXPIRED->value => [],
        ];
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, self::transitions()[$this->value] ?? [], true);
    }

    /** A return that can no longer move anywhere. */
    public function isTerminal(): bool
    {
        return self::transitions()[$this->value] === [];
    }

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
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }

        return in_array((int) $value, self::getValues(), true);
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
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
