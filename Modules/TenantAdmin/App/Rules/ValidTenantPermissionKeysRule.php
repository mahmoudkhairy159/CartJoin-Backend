<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\TenantAdmin\App\Repositories\TenantPermissionRepository;

/**
 * GAP-001: a tenant role's `permissions` payload must only contain keys that
 * exist in the tenant ACL catalog (`Modules/TenantAdmin/config/tenant_acl.php`
 * merged with every other module's `tenant_acl.php`) — mirrors the Admin
 * module's `ValidPermissionKeysRule`.
 */
class ValidTenantPermissionKeysRule implements ValidationRule
{
    private array $invalidKeys = [];

    private array $nonStringKeys = [];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $validKeys = app(TenantPermissionRepository::class)->getValidPermissionKeys();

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
                $message = __('tenantadmin::app.tenant.tenant-roles.invalid-permissions-detailed', [
                    'non_string' => implode(', ', array_map('json_encode', $this->nonStringKeys)),
                    'unknown' => implode(', ', $this->invalidKeys),
                ]);
            } elseif ($this->nonStringKeys) {
                $message = __('tenantadmin::app.tenant.tenant-roles.invalid-permissions-with-non-string', [
                    'values' => implode(', ', array_map('json_encode', $this->nonStringKeys)),
                ]);
            } else {
                $message = __('tenantadmin::app.tenant.tenant-roles.invalid-permissions-with-unknown', [
                    'keys' => implode(', ', $this->invalidKeys),
                ]);
            }

            $fail($message);
        }
    }
}
