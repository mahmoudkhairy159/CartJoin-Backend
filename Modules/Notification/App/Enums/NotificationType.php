<?php

declare(strict_types=1);

namespace Modules\Notification\App\Enums;

use Illuminate\Support\Facades\Lang;

enum NotificationType: string
{
    case CUSTOM = 'custom';

    case CUSTOMER_CREATED = 'customer_created';
    case CUSTOMER_UPDATED = 'customer_updated';
    case CUSTOMER_ACTIVATED = 'customer_activated';
    case CUSTOMER_DEACTIVATED = 'customer_deactivated';

    case TENANT_CREATED = 'tenant_created';
    case TENANT_UPDATED = 'tenant_updated';

    case PAYMENT_RECEIVED = 'payment_received';
    case PAYMENT_FAILED = 'payment_failed';

    case NEW_POLICY_UPDATE = 'new_policy_update';
    case SYSTEM_ANNOUNCEMENT = 'system_announcement';
    case SYSTEM_UPDATE = 'system_update';

    public function label(): int
    {
        return match ($this) {
            self::CUSTOM => 1,
            self::CUSTOMER_CREATED => 2,
            self::CUSTOMER_UPDATED => 3,
            self::CUSTOMER_ACTIVATED => 4,
            self::CUSTOMER_DEACTIVATED => 5,
            self::TENANT_CREATED => 6,
            self::TENANT_UPDATED => 7,
            self::PAYMENT_RECEIVED => 8,
            self::PAYMENT_FAILED => 9,
            self::NEW_POLICY_UPDATE => 10,
            self::SYSTEM_ANNOUNCEMENT => 11,
            self::SYSTEM_UPDATE => 12,
        };
    }

    public function isSystem(): bool
    {
        return $this !== self::CUSTOM;
    }

    public static function systemTypes(): array
    {
        return array_filter(
            self::cases(),
            fn ($type) => $type->isSystem()
        );
    }

    public function getTitleTranslationKey(): string
    {
        return "notification::system.{$this->value}.title";
    }

    public function getMessageTranslationKey(): string
    {
        return "notification::system.{$this->value}.message";
    }

    public function getTitle(?string $locale = null, array $replacements = []): string
    {
        $key = $this->getTitleTranslationKey();
        $title = Lang::get($key, $replacements, $locale);

        return $title === $key ? $this->getDefaultTitle() : $title;
    }

    public function getMessage(?string $locale = null, array $replacements = []): string
    {
        $key = $this->getMessageTranslationKey();
        $message = Lang::get($key, $replacements, $locale);

        return $message === $key ? $this->getDefaultMessage() : $message;
    }

    public function getTranslations(array $locales = ['en', 'ar'], array $replacements = []): array
    {
        $translations = [];

        foreach ($locales as $locale) {
            $translations[$locale] = [
                'title' => $this->getTitle($locale, $replacements),
                'message' => $this->getMessage($locale, $replacements),
            ];
        }

        return $translations;
    }

    protected function getDefaultTitle(): string
    {
        return match ($this) {
            self::CUSTOM => 'Notification',
            default => ucwords(str_replace('_', ' ', $this->value)),
        };
    }

    protected function getDefaultMessage(): string
    {
        return 'You have a new notification.';
    }

    public function getCategory(): string
    {
        return match ($this) {
            self::CUSTOMER_CREATED,
            self::CUSTOMER_UPDATED,
            self::CUSTOMER_ACTIVATED,
            self::CUSTOMER_DEACTIVATED => 'customer',

            self::TENANT_CREATED,
            self::TENANT_UPDATED => 'tenant',

            self::PAYMENT_RECEIVED,
            self::PAYMENT_FAILED => 'payment',

            self::NEW_POLICY_UPDATE,
            self::SYSTEM_ANNOUNCEMENT,
            self::SYSTEM_UPDATE => 'system',

            self::CUSTOM => 'custom',
        };
    }
}
