<?php

declare(strict_types=1);

namespace Modules\Auth\App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * SEC-008 — single reusable customer password-complexity policy. Applied to
 * every write surface (registration, change-password, reset-password,
 * import, administrative reset) so recovery can never persist a password
 * weaker than authenticated change-password would accept.
 */
class StrongPasswordRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;

        if (
            ! preg_match('/[A-Z]/', $value) ||
            ! preg_match('/[a-z]/', $value) ||
            ! preg_match('/[0-9]/', $value) ||
            ! preg_match('/[\W_]/', $value)
        ) {
            $fail(__('driver::validation.password.complexity'));
        }
    }
}
