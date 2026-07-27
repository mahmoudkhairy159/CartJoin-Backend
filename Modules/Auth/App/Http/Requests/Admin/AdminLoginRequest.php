<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * REQ-026-001 — Account enumeration prevention.
 *
 * The previous version ran a raw `DB::table('admins')->where(...)->exists()`
 * closure here, returning a distinct 422 validation error for a non-existent
 * identity *before* the login attempt logic ran. That made valid identities
 * enumerable by response shape (422 "invalid" vs. the generic auth failure
 * returned for a wrong password) and also bypassed the Repository layer
 * (constitution Principle II).
 *
 * Identity existence is now resolved exclusively inside `AuthService::login()`
 * via `AdminRepository::findByIdentity()`, and every failure cause (unknown
 * identity, wrong password) surfaces the same generic auth-failure response.
 */
class AdminLoginRequest extends BaseFormRequest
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
            'identity' => 'username/email',
        ];
    }
}
