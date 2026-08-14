<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Support;

/**
 * Flattens the `vendor-acl` config tree (config/vendor_acl.php, merged from
 * every module's own vendor_acl.php) into the flat list of valid permission
 * keys (e.g. "vendor-staff.show"). Used to allowlist role permission grants
 * (GAP-002) so a caller can never invent an unknown permission key.
 */
final class VendorAclPermissionKeys
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $keys = [];

        foreach (config('vendor-acl', []) as $group) {
            foreach ($group['permissions'] ?? [] as $permission) {
                if (isset($permission['key'])) {
                    $keys[] = $permission['key'];
                }
            }
        }

        return array_values(array_unique($keys));
    }
}
