<?php

declare(strict_types=1);

namespace Modules\Admin\App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Admin\App\Repositories\PermissionRepository;

class ValidPermissionKeysRule implements ValidationRule
{
    private array $invalidKeys = [];

    private array $nonStringKeys = [];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $validKeys = app(PermissionRepository::class)->getValidPermissionKeys();

        foreach ($value as $key => $permission) {
            if (! is_string($permission)) {
                $this->nonStringKeys[] = $permission;

                continue;
            }

            if (! in_array($permission, $validKeys, true)) {
                $this->invalidKeys[] = $permission;
            }
        }

        if ($this->invalidKeys || $this->nonStringKeys) {
            if ($this->nonStringKeys && $this->invalidKeys) {
                $message = __('admin::app.roles.invalid-permissions-detailed', [
                    'non_string' => implode(', ', array_map('json_encode', $this->nonStringKeys)),
                    'unknown' => implode(', ', $this->invalidKeys),
                ]);
            } elseif ($this->nonStringKeys) {
                $message = __('admin::app.roles.invalid-permissions-with-non-string', [
                    'values' => implode(', ', array_map('json_encode', $this->nonStringKeys)),
                ]);
            } else {
                $message = __('admin::app.roles.invalid-permissions-with-unknown', [
                    'keys' => implode(', ', $this->invalidKeys),
                ]);
            }

            $fail($message);
        }
    }
}
