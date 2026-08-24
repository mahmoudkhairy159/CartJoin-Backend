<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Support\VendorAclPermissionKeys;

/**
 * Seeds vendor roles for every existing vendor using the same payload shape as
 * StoreVendorRoleRequest: vendor_id, permission_type (all|custom), permissions[].
 *
 * Templates per vendor:
 *  - Owner (all) — full access; permissions null
 *  - Operations Staff (custom) — day-to-day ops keys
 *  - Catalog Manager (custom) — catalog / pricing keys
 *  - Finance Viewer (custom) — read-only finance keys
 *
 * Permission keys are filtered through VendorAclPermissionKeys::all() so only
 * keys that exist in the merged vendor-acl config are stored.
 */
class VendorAdminRoleSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vendorIds = DB::table('vendors')->pluck('id');

        if ($vendorIds->isEmpty()) {
            $this->command->warn('No vendors found. Please seed vendors before vendor roles.');
            $this->seedStatistics('VendorAdminRoleSeeder', [
                'Status' => 'skipped — no vendors',
            ]);

            return;
        }

        $allowedKeys = VendorAclPermissionKeys::all();
        $templates = $this->roleTemplates($allowedKeys);

        if ($templates === []) {
            $this->command->warn('No vendor role templates could be built (vendor-acl empty?).');
            $this->seedStatistics('VendorAdminRoleSeeder', [
                'Status' => 'skipped — no permission keys / templates',
            ]);

            return;
        }

        $created = 0;
        $existing = 0;

        foreach ($vendorIds as $vendorId) {
            foreach ($templates as $template) {
                $payload = [
                    'vendor_id' => (int) $vendorId,
                    'permission_type' => $template['permission_type'],
                    'permissions' => $template['permissions'],
                ];

                if ($this->ensureRole($payload)) {
                    $created++;
                } else {
                    $existing++;
                }
            }
        }

        $this->seedStatistics('VendorAdminRoleSeeder', [
            'Vendors covered' => $vendorIds->count(),
            'Role templates per vendor' => count($templates),
            'Roles created this run' => $created,
            'Roles already present' => $existing,
            'Allowed ACL keys available' => count($allowedKeys),
            'Rows in vendor_roles' => VendorRole::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @param  list<string>  $allowedKeys
     * @return list<array{permission_type: string, permissions: ?list<string>}>
     */
    private function roleTemplates(array $allowedKeys): array
    {
        $templates = [
            [
                // StoreVendorRoleRequest: permission_type=all → permissions cleared
                'permission_type' => 'all',
                'permissions' => null,
            ],
            [
                'permission_type' => 'custom',
                'permissions' => $this->intersectKeys($allowedKeys, [
                    'dashboard.show',
                    'my-vendor.show',
                    'vendor-staff.show',
                    'orders.show',
                    'orders.update_status',
                    'vendor.shipments.show',
                    'vendor.shipments.tracking',
                    'returns.show',
                    'reviews.show',
                    'reviews.respond',
                    'faqs.show',
                    'faq-categories.show',
                    'settings.show',
                ]),
            ],
            [
                'permission_type' => 'custom',
                'permissions' => $this->intersectKeys($allowedKeys, [
                    'dashboard.show',
                    'my-vendor.show',
                    'vendor.products.show',
                    'vendor.products.create',
                    'vendor.products.update',
                    'vendor.products.destroy',
                    'vendor.products.submit',
                    'pricing.product-prices.show',
                    'pricing.product-prices.create',
                    'pricing.product-prices.update',
                    'pricing.product-prices.destroy',
                    'brands.show',
                    'vendor.colors.show',
                    'vendor.tags.show',
                ]),
            ],
            [
                'permission_type' => 'custom',
                'permissions' => $this->intersectKeys($allowedKeys, [
                    'dashboard.show',
                    'my-vendor.show',
                    'settlements.show',
                    'settlements.export',
                    'payouts.show',
                    'commission.show',
                    'refunds.show',
                    'reports.show',
                    'reports.export',
                    'vendor-payout-accounts.show',
                    'vendor-documents.show',
                ]),
            ],
        ];

        // Drop custom templates that ended up with zero valid keys (ACL not loaded).
        return array_values(array_filter(
            $templates,
            static fn (array $t): bool => $t['permission_type'] === 'all'
                || (is_array($t['permissions']) && $t['permissions'] !== [])
        ));
    }

    /**
     * @param  list<string>  $allowedKeys
     * @param  list<string>  $desired
     * @return list<string>
     */
    private function intersectKeys(array $allowedKeys, array $desired): array
    {
        $allowed = array_flip($allowedKeys);

        return array_values(array_filter(
            $desired,
            static fn (string $key): bool => isset($allowed[$key])
        ));
    }

    /**
     * Idempotently ensure a role exists for the vendor.
     *
     * @param  array{vendor_id: int, permission_type: string, permissions: ?list<string>}  $payload
     * @return bool true when a new row was created
     */
    private function ensureRole(array $payload): bool
    {
        $permissionType = $payload['permission_type'];

        if ($permissionType === 'all') {
            $role = VendorRole::withoutGlobalScopes()->firstOrCreate(
                [
                    'vendor_id' => $payload['vendor_id'],
                    'permission_type' => VendorRolePermissionType::ALL->value,
                ],
                [
                    'vendor_id' => $payload['vendor_id'],
                    'permission_type' => 'all',
                    'permissions' => null,
                ]
            );

            return $role->wasRecentlyCreated;
        }

        $desired = $this->normalizePermissionList($payload['permissions'] ?? []);

        $existing = VendorRole::withoutGlobalScopes()
            ->where('vendor_id', $payload['vendor_id'])
            ->where('permission_type', VendorRolePermissionType::CUSTOM->value)
            ->get()
            ->first(function (VendorRole $role) use ($desired): bool {
                return $this->normalizePermissionList($role->permissions ?? []) === $desired;
            });

        if ($existing !== null) {
            return false;
        }

        VendorRole::withoutGlobalScopes()->create([
            'vendor_id' => $payload['vendor_id'],
            'permission_type' => 'custom',
            'permissions' => $desired,
        ]);

        return true;
    }

    /**
     * @param  array<int, string>|null  $permissions
     * @return list<string>
     */
    private function normalizePermissionList(?array $permissions): array
    {
        $list = array_values(array_unique(array_filter(
            $permissions ?? [],
            static fn ($key): bool => is_string($key) && $key !== ''
        )));
        sort($list);

        return $list;
    }
}
