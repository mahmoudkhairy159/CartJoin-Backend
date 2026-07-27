<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Vendor;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * REQ-026-001 — Account enumeration prevention.
 *
 * The previous version ran a raw `DB::table('vendor_admins')->...->exists()`
 * closure here, returning a distinct 422 for a non-existent identity before the
 * login attempt ran. That leaked account existence by response shape and
 * bypassed the Repository layer (constitution Principle II). Identity existence
 * is now resolved only inside `AuthService::login()` via the repository, and
 * every failure cause surfaces the same generic auth-failure response.
 */
class VendorAdminLoginRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'identity' => ['required', 'string'],
            'password' => ['required'],
        ];
    }

    public function attributes(): array
    {
        return [
            'identity' => 'email',
        ];
    }
}
