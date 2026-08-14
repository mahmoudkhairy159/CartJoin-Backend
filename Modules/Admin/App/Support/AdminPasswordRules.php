<?php

declare(strict_types=1);

namespace Modules\Admin\App\Support;

/**
 * Canonical Admin password composition policy (SEC-005).
 *
 * Every Admin credential write — FormRequests, import, bootstrap — must use
 * these rules so bulk ingestion cannot weaken interactive API requirements.
 */
final class AdminPasswordRules
{
    public const REGEX = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/';

    /**
     * @return list<string>
     */
    public static function rules(bool $required = true, bool $confirmed = false): array
    {
        $rules = [
            $required ? 'required' : 'nullable',
            'string',
            'min:8',
            'max:256',
            'regex:'.self::REGEX,
        ];

        if ($confirmed) {
            $rules[] = 'confirmed';
        }

        return $rules;
    }
}
