<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Cms\App\Support\CmsContent;
use Modules\Faqs\App\Models\Faq;

final class FaqContent
{
    public const LOCALES = ['en', 'ar'];

    public static function answerHtml(?string $answer): ?string
    {
        return app(CmsContent::class)->html($answer, httpsImages: true);
    }

    public static function prepareAnswers(array $data): array
    {
        foreach (self::LOCALES as $locale) {
            if (isset($data[$locale]['answer'])) {
                $data[$locale]['answer'] = self::answerHtml($data[$locale]['answer']);
            }
        }

        return $data;
    }

    public static function prepareTranslations(Model $record, array $data): array
    {
        $fields = $record instanceof Faq ? ['question', 'answer'] : ['name'];
        foreach (self::LOCALES as $locale) {
            if (! isset($data[$locale])) {
                continue;
            }

            $translation = $record->exists ? $record->translate($locale, false) : null;
            foreach ($fields as $field) {
                if (array_key_exists($field, $data[$locale]) || $translation === null) {
                    $data[$locale][$field] = $data[$locale][$field] ?? '';
                }
            }
        }

        return self::prepareAnswers($data);
    }

    /** @return array<string, bool> */
    public static function translationStatus(Model $record, array $changes = []): array
    {
        $status = [];
        foreach (self::LOCALES as $locale) {
            $translation = $record->exists ? $record->translate($locale, false) : null;
            $fields = $record instanceof Faq ? ['question', 'answer'] : ['name'];
            $status[$locale] = true;

            foreach ($fields as $field) {
                $value = $changes[$locale][$field] ?? $translation?->{$field};
                if ($field === 'answer') {
                    $value = html_entity_decode(strip_tags(self::answerHtml($value) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }

                if (preg_match('/[^\p{Z}\p{Cf}\s]/u', $value ?? '') !== 1) {
                    $status[$locale] = false;
                }
            }
        }

        return $status;
    }

    public static function requireCompleteTranslations(Model $record, array $changes = []): void
    {
        $errors = [];
        foreach (self::translationStatus($record, $changes) as $locale => $complete) {
            if (! $complete) {
                $errors[$locale] = __('faqs::app.publication.translation-required');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
