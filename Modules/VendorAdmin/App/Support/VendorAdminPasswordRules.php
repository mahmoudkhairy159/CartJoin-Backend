<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Support;

/**
 * Canonical VendorAdmin password composition policy (SEC-003).
 *
 * Every credential write path — Store/UpdateVendorAdminRequest (Admin and
 * Vendor surfaces) and the staff importer — must use these rules so bulk
 * ingestion cannot create an active account with a weaker password than the
 * interactive APIs would ever accept.
 */
final class VendorAdminPasswordRules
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
