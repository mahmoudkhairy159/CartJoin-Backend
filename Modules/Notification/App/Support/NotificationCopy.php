<?php

declare(strict_types=1);

namespace Modules\Notification\App\Support;

final class NotificationCopy
{
    /** @return array<string, array{title: string, message: string}> */
    public static function commerce(string $key, array $replacements = []): array
    {
        $translations = [];
        foreach (['en', 'ar'] as $locale) {
            $translations[$locale] = [
                'title' => __("notification::commerce.{$key}.title", $replacements, $locale),
                'message' => __("notification::commerce.{$key}.message", $replacements, $locale),
            ];
        }

        return $translations;
    }
}
