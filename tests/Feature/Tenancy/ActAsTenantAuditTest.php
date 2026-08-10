<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Services\Tenancy\CentralTenantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class ActAsTenantAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_act_as_is_permissioned_audited_and_always_torn_down(): void
    {
        $role = Role::query()->create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $admin = Admin::query()->create([
            'name' => 'Central Admin', 'username' => 'central-admin',
            'email' => 'central-admin@example.test', 'phone' => '+201000000002',
            'password' => 'Secret-1!', 'role_id' => $role->id, 'is_active' => 1,
        ]);
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $this->actingAs($admin, 'admin-api');

        $audit = $this->mock(AuditLogServiceInterface::class);
        $audit->shouldReceive('record')->twice()->withArgs(
            static fn (string $event, $model, array $properties, $actor): bool => str_starts_with($event, 'tenancy.act-as-')
                && $model->is($tenant)
                && $actor->is($admin)
                && $properties['tenant_id'] === $tenant->id
                && $properties['reason'] === 'support investigation',
        );

        app(CentralTenantService::class)->forTenant(
            (int) $tenant->id,
            function () use ($tenant): void {
                self::assertSame($tenant->id, app(TenantContextInterface::class)->id());
            },
            'support investigation',
        );

        self::assertNull(app(TenantContextInterface::class)->id());
    }
}
