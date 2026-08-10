<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Scopes\ActiveScope;
use App\Services\Tenancy\CentralTenantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Faqs\App\Repositories\FaqRepository;
use Stancl\Tenancy\Database\TenantScope;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CentralAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_cross_tenant_service_refuses_actor_without_permission(): void
    {
        $role = Role::query()->create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => []]);
        $admin = Admin::query()->create([
            'name' => 'Restricted Admin', 'username' => 'restricted-central',
            'email' => 'restricted-central@example.test', 'phone' => '+201000000001',
            'password' => 'Secret-1!', 'role_id' => $role->id, 'is_active' => 1,
        ]);
        $this->actingAs($admin, 'admin-api');

        $this->expectException(HttpException::class);
        app(CentralTenantService::class)->withoutTenancy(static fn (): array => []);
    }

    public function test_missing_context_fails_closed_for_a_tenant_owned_repository(): void
    {
        $query = app(FaqRepository::class)->getAll();

        self::assertStringContainsString('1 = 0', $query->toSql());
    }

    public function test_permitted_platform_repository_query_explicitly_bypasses_both_scopes_and_is_audited(): void
    {
        $role = Role::query()->create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $admin = Admin::query()->create([
            'name' => 'Central Reader', 'username' => 'central-reader',
            'email' => 'central-reader@example.test', 'phone' => '+201000000003',
            'password' => 'Secret-1!', 'role_id' => $role->id, 'is_active' => 1,
        ]);
        $this->actingAs($admin, 'admin-api');

        $audit = $this->mock(AuditLogServiceInterface::class);
        $audit->shouldReceive('record')->twice();

        $query = app(FaqRepository::class)->getAll();

        self::assertStringNotContainsString('1 = 0', $query->toSql());
        self::assertContains(TenantScope::class, $query->removedScopes());
        self::assertContains(ActiveScope::class, $query->removedScopes());
    }
}
