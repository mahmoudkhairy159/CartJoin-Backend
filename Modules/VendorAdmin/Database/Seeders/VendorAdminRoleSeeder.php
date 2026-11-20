<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Support\VendorAclPermissionKeys;

/**
 * Seeds vendor roles for every existing vendor using the same payload shape as
 * StoreVendorRoleRequest: vendor_id, permission_type, permissions[], plus
 * translatable en/ar name + description (mirrors TenantRole).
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
                    'en' => $template['en'],
                    'ar' => $template['ar'],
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
     * @return list<array<string, mixed>>
     */
    private function roleTemplates(array $allowedKeys): array
    {
        $templates = [
            [
                'permission_type' => 'all',
                'permissions' => null,
                'en' => [
                    'name' => 'Owner',
                    'description' => 'Full access owner role for the vendor organization',
                ],
                'ar' => [
                    'name' => 'المالك',
                    'description' => 'دور المالك بصلاحيات كاملة لمؤسسة المورد',
                ],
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
                'en' => [
                    'name' => 'Operations Staff',
                    'description' => 'Day-to-day operations: orders, shipments, reviews, and support content',
                ],
                'ar' => [
                    'name' => 'طاقم العمليات',
                    'description' => 'عمليات يومية: الطلبات والشحنات والمراجعات ومحتوى الدعم',
                ],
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
                'en' => [
                    'name' => 'Catalog Manager',
                    'description' => 'Manage products, prices, brands, and catalog metadata',
                ],
                'ar' => [
                    'name' => 'مدير الكتالوج',
                    'description' => 'إدارة المنتجات والأسعار والعلامات وبيانات الكتالوج',
                ],
            ],
            [
                'permission_type' => 'custom',
                'permissions' => $this->intersectKeys($allowedKeys, [
                    'dashboard.show',
                    'my-vendor.show',
                    'settlements.show',
                    'payouts.show',
                    'commission.show',
                    'refunds.show',
                    'reports.show',
                    'reports.export',
                    'vendor-payout-accounts.show',
                    'vendor-documents.show',
                ]),
                'en' => [
                    'name' => 'Finance Viewer',
                    'description' => 'Read-only access to settlements, payouts, commissions, and reports',
                ],
                'ar' => [
                    'name' => 'مراجع المالية',
                    'description' => 'صلاحية قراءة فقط للتسويات والمدفوعات والعمولات والتقارير',
                ],
            ],
        ];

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
     * @param  array<string, mixed>  $payload
     * @return bool true when a new row was created
     */
    private function ensureRole(array $payload): bool
    {
        $permissionType = $payload['permission_type'];
        $en = $payload['en'];
        $ar = $payload['ar'];
        unset($payload['en'], $payload['ar']);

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

            $this->syncTranslations($role, $en, $ar);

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
            $this->syncTranslations($existing, $en, $ar);

            return false;
        }

        $role = VendorRole::withoutGlobalScopes()->create([
            'vendor_id' => $payload['vendor_id'],
            'permission_type' => 'custom',
            'permissions' => $desired,
        ]);

        $this->syncTranslations($role, $en, $ar);

        return true;
    }

    /**
     * @param  array{name: string, description: string}  $en
     * @param  array{name: string, description: string}  $ar
     */
    private function syncTranslations(VendorRole $role, array $en, array $ar): void
    {
        $role->loadMissing('translations');
        $role->translateOrNew('en')->name = $en['name'];
        $role->translateOrNew('en')->description = $en['description'];
        $role->translateOrNew('ar')->name = $ar['name'];
        $role->translateOrNew('ar')->description = $ar['description'];
        $role->save();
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
