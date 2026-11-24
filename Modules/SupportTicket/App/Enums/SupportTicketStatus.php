<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Enums;

enum SupportTicketStatus: int
{
    case SUBMITTED = 1;
    case REVIEWING = 2;
    case RESOLVED = 3;
    case REJECTED = 4;
    case WAITING_ON_CUSTOMER = 5;
    case CLOSED = 6;

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => __('supportticket::app.support-tickets.status.submitted'),
            self::REVIEWING => __('supportticket::app.support-tickets.status.reviewing'),
            self::RESOLVED => __('supportticket::app.support-tickets.status.resolved'),
            self::REJECTED => __('supportticket::app.support-tickets.status.rejected'),
            self::WAITING_ON_CUSTOMER => __('supportticket::app.support-tickets.status.waiting-on-customer'),
            self::CLOSED => __('supportticket::app.support-tickets.status.closed'),
        };
    }

    public static function openValues(): array
    {
        return [self::SUBMITTED->value, self::REVIEWING->value, self::WAITING_ON_CUSTOMER->value];
    }

    public function isOpen(): bool
    {
        return in_array($this->value, self::openValues(), true);
    }

    /** @return list<self> */
    public function allowedTransitions(bool $customer): array
    {
        $allowed = $customer
            ? match ($this) {
                self::SUBMITTED, self::REVIEWING, self::WAITING_ON_CUSTOMER => [self::CLOSED],
                self::RESOLVED => [self::REVIEWING, self::CLOSED],
                default => [],
            }
        : match ($this) {
            self::SUBMITTED, self::REVIEWING, self::WAITING_ON_CUSTOMER => [self::REVIEWING, self::WAITING_ON_CUSTOMER, self::RESOLVED, self::REJECTED],
            self::RESOLVED => [self::REVIEWING, self::CLOSED],
            default => [],
        };

        return array_values(array_filter($allowed, fn (self $target): bool => $target !== $this));
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
    }
}
