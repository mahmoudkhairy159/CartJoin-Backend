<?php

declare(strict_types=1);

namespace Modules\Tenant\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Contracts\MerchantLifecycleReadInterface;
use Modules\Tenant\App\Enums\MerchantLifecycleEventKind;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Tests\TestCase;

final class MerchantLifecycleEvidenceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function clock(string $time): void
    {
        $time = CarbonImmutable::parse($time);
        CarbonImmutable::setTestNow($time);
        Carbon::setTestNow($time);
    }

    public function test_actual_owner_login_retains_first_genuine_access_without_test_login_poisoning(): void
    {
        $this->clock('2026-11-20T09:00:00.900000Z');
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $owner = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'password' => 'Sup3rSecret!1', 'is_owner' => 1, 'is_active' => 1, 'blocked' => 0]);
        config(['tenant.merchant_lifecycle_source_is_test' => true]);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id)->postJson('/api/tenant/v1/auth/login', [
            'identity' => $owner->email, 'password' => 'Sup3rSecret!1',
        ])->assertOk();
        config(['tenant.merchant_lifecycle_source_is_test' => false]);
        $this->clock('2026-11-20T09:00:01.100000Z');
        $this->withHeader('X-Tenant-ID', (string) $tenant->id)->postJson('/api/tenant/v1/auth/login', [
            'identity' => $owner->email, 'password' => 'Sup3rSecret!1',
        ])->assertOk();
        $row = app(MerchantLifecycleReadInterface::class)->forTenants([$tenant->id], CarbonImmutable::parse('2026-11-21'))[$tenant->id];
        $this->assertSame('2026-11-20T09:00:00.900000+00:00', $row['occurred_at']);
        $this->assertSame('2026-11-20T09:00:01.100000+00:00', $row['owner_access']['occurred_at']);
        $this->assertTrue($row['owner_access']['first_proven']);
        $this->assertFalse($row['is_test']);
        DB::table('tenant_admins')->where('id', $owner->id)->update(['deleted_by_user_at' => now(), 'last_login_at' => null]);
        $after = app(MerchantLifecycleReadInterface::class)->forTenants([$tenant->id], CarbonImmutable::parse('2026-11-21'))[$tenant->id];
        $this->assertSame($row['owner_access'], $after['owner_access']);
    }

    public function test_failed_login_does_not_create_access_and_exact_knowledge_boundary_is_exclusive(): void
    {
        $this->clock('2026-11-20T09:00:00.900000Z');
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $owner = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'password' => 'Sup3rSecret!1', 'is_owner' => 1, 'is_active' => 1, 'blocked' => 0]);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id)->postJson('/api/tenant/v1/auth/login', [
            'identity' => $owner->email, 'password' => 'Incorrect-Password',
        ])->assertUnauthorized();
        $this->assertSame(0, DB::table('tenant_merchant_events')->where('kind', MerchantLifecycleEventKind::OWNER_ACCESS->value)->count());
        app(TenantContextInterface::class)->end();
        $read = app(MerchantLifecycleReadInterface::class);
        $this->assertSame([], $read->forTenants([$tenant->id], CarbonImmutable::parse('2026-11-20T09:00:00.900000Z')));
        $this->assertArrayHasKey($tenant->id, $read->forTenants([$tenant->id], CarbonImmutable::parse('2026-11-20T09:00:00.900001Z')));
    }

    public function test_actual_parent_rollback_removes_business_inception(): void
    {
        $this->clock('2026-11-20T09:00:00.900000Z');
        $before = DB::table('tenant_merchant_events')->count();
        DB::beginTransaction();
        $tenant = Tenant::factory()->create();
        $this->assertTrue(DB::table('tenant_merchant_events')->where('tenant_id', $tenant->id)->exists());
        DB::rollBack();
        $this->assertSame($before, DB::table('tenant_merchant_events')->count());
    }
}
