<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LEGACY = [
        'tenant-branches.show' => 'my-tenant-management.show',
        'tenant-branches.create' => 'my-tenant-management.store',
        'tenant-branches.update' => 'my-tenant-management.update',
        'tenant-branches.destroy' => 'my-tenant-management.destroy',
        'tenant-branches.lifecycle' => 'my-tenant-management.update',
    ];

    public function up(): void
    {
        $this->rewrite(function (array $permissions): array {
            $grants = array_filter(self::LEGACY, fn (string $legacy): bool => in_array($legacy, $permissions, true));

            return array_values(array_unique(array_merge($permissions, array_keys($grants))));
        });
    }

    public function down(): void
    {
        $this->rewrite(fn (array $permissions): array => array_values(array_diff($permissions, array_keys(self::LEGACY))));
    }

    private function rewrite(Closure $change): void
    {
        DB::table('tenant_roles')->whereNotNull('permissions')->select(['id', 'permissions'])
            ->chunkById(200, function ($roles) use ($change): void {
                foreach ($roles as $role) {
                    $permissions = json_decode($role->permissions, true);
                    if (! is_array($permissions) || ! array_is_list($permissions) || array_filter($permissions, fn ($value) => ! is_string($value)) !== []) {
                        continue;
                    }
                    $updated = $change($permissions);
                    if ($updated !== $permissions) {
                        DB::table('tenant_roles')->where('id', $role->id)->update(['permissions' => json_encode($updated, JSON_THROW_ON_ERROR)]);
                    }
                }
            });
    }
};
