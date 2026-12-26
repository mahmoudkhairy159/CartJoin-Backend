<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Enums\VendorExportJobStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Exports\VendorAdminsExport;
use Modules\VendorAdmin\App\Jobs\ExportVendorAdminsJob;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorAdminInvite;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Models\VendorStaffExportJob;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * REQ-031-008 (HIGH) / US5 — full VendorAdmin CRUD coverage across both guards
 * (admin-api and vendor-api), pinning the 401/403/422/200/201/404 responses
 * and the already-correct vendor-identity scoping (404-not-403 cross-vendor).
 */
class VendorAdminControllerTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendorA;

    private Vendor $vendorB;

    private VendorRole $roleA;

    private VendorAdmin $staffA;

    private Tenant $tenantA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendorA = Vendor::create([
            'slug' => 'crud-a',
            'email' => 'crud-a@example.test',
            'phone' => '+1000000601',
            'is_active' => 1,
        ]);
        $this->vendorB = Vendor::create([
            'slug' => 'crud-b',
            'email' => 'crud-b@example.test',
            'phone' => '+1000000602',
            'is_active' => 1,
        ]);

        $this->roleA = VendorRole::create([
            'vendor_id' => $this->vendorA->id,
            'permission_type' => 'all',
        ]);
        VendorRole::create([
            'vendor_id' => $this->vendorB->id,
            'permission_type' => 'all',
        ]);

        $this->staffA = VendorAdmin::create([
            'vendor_id' => $this->vendorA->id,
            'role_id' => $this->roleA->id,
            'name' => 'Staff A',
            'email' => 'staff-a@example.test',
            'phone' => '+12025550607',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'CRUD_TENANT_A',
            'email' => 'crud-tenant-a@example.test',
            'phone' => '+1000000603',
            'is_active' => 1,
        ]);
        TenantVendor::create([
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $this->vendorA->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    /**
     * A vendor admin belonging to Vendor A with the all-permissions role.
     */
    private function vendorPortalAdminA(): VendorAdmin
    {
        return VendorAdmin::create([
            'vendor_id' => $this->vendorA->id,
            'role_id' => $this->roleA->id,
            'name' => 'Portal Admin A',
            'email' => 'portal-a@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);
    }

    /**
     * Minimal valid staff-creation payload (Admin surface accepts vendor_id).
     */
    private function storePayload(): array
    {
        return [
            'vendor_id' => $this->vendorA->id,
            'role_id' => $this->roleA->id,
            'name' => 'New Staff Member',
            'phone' => '+12025550605',
            'email' => 'new-staff@example.test',
            'password' => 'Sup3rSecret!1',
            'password_confirmation' => 'Sup3rSecret!1',
        ];
    }

    // ---------------------------------------------------------------
    // 401 — unauthenticated
    // ---------------------------------------------------------------

    public function test_admin_index_requires_authentication(): void
    {
        $this->getJson('/api/admin/v1/vendor-admins')->assertUnauthorized();
    }

    public function test_vendor_index_requires_authentication(): void
    {
        $this->getJson('/api/vendor/v1/vendor-staff')->assertUnauthorized();
    }

    // ---------------------------------------------------------------
    // Admin surface (admin-api)
    // ---------------------------------------------------------------

    public function test_staff_exports_reject_malformed_filters_before_dispatch(): void
    {
        Queue::fake();
        $this->actingAsPlatformAdmin()
            ->postJson('/api/admin/v1/vendor-admins/export?vendorId[]=1', ['isOwner' => ['0'], 'roleId' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['vendorId', 'isOwner', 'roleId']);

        $this->actingAs($this->vendorPortalAdminA(), 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff/export?search[]=a&dateRange[0][]=x&dateRange[1]=2026-11-10')
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'dateRange.0']);
        $this->getJson('/api/vendor/v1/vendor-staff/export?dateRange[]=2026-11-10&dateRange[]=2026-11-08')
            ->assertUnprocessable()->assertJsonValidationErrors('dateRange.1');
        Queue::assertNotPushed(ExportVendorAdminsJob::class);
        self::assertSame(0, VendorStaffExportJob::query()->count());
    }

    public function test_staff_export_uses_verified_workspace_and_includes_the_last_day(): void
    {
        Queue::fake();
        $actor = $this->vendorPortalAdminA();
        $this->staffA->forceFill(['is_active' => 0, 'is_owner' => 0, 'created_at' => '2026-11-10 23:59:59'])->save();
        VendorAdmin::factory()->forVendor($this->vendorA->id)->create([
            'role_id' => $this->roleA->id, 'is_active' => 0, 'is_owner' => 0, 'created_at' => '2026-11-11 00:00:00',
        ]);
        $result = $this->actingAs($actor, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff/export?'.http_build_query([
                'vendorId' => $this->vendorB->id, 'tenantId' => 9999, 'roleId' => $this->roleA->id,
                'isActive' => 0, 'isOwner' => 0, 'dateRange' => ['2026-11-10', '2026-11-10'],
                'page' => 2, 'per_page' => 10, 'sortBy' => 'name',
            ]))->assertOk()->assertJsonPath('data.estimated_count', 1);

        $job = VendorStaffExportJob::where('public_id', $result->json('data.job_id'))->firstOrFail();
        self::assertSame($actor->id, $job->requester_id);
        self::assertSame($this->tenantA->id, $job->tenant_id);
        self::assertSame($this->vendorA->id, $job->vendor_id);
        self::assertSame($this->vendorA->id, $job->filters['vendorId']);
        self::assertSame('0', $job->filters['isActive']);
        self::assertArrayNotHasKey('tenantId', $job->filters);
        self::assertArrayNotHasKey('page', $job->filters);
        self::assertSame([$this->staffA->id], (new VendorAdminsExport($job->filters, 1000))->query()->pluck('id')->all());
    }

    public function test_platform_staff_export_preserves_query_vendor_and_false_body_flags(): void
    {
        Queue::fake();
        $this->staffA->update(['is_active' => 0, 'is_owner' => 0]);
        $this->vendorPortalAdminA();
        $result = $this->actingAsPlatformAdmin()
            ->postJson('/api/admin/v1/vendor-admins/export?vendorId='.$this->vendorA->id.'&roleId='.$this->roleA->id, [
                'isActive' => false, 'isOwner' => false,
            ])->assertOk()->assertJsonPath('data.estimated_count', 1);
        $job = VendorStaffExportJob::where('public_id', $result->json('data.job_id'))->firstOrFail();
        self::assertNull($job->vendor_id);
        self::assertNull($job->tenant_id);
        self::assertSame((string) $this->vendorA->id, $job->filters['vendorId']);
        self::assertFalse($job->filters['isActive']);
        self::assertFalse($job->filters['isOwner']);
        self::assertSame([$this->staffA->id], (new VendorAdminsExport($job->filters, 1000))->query()->pluck('id')->all());
    }

    public function test_admin_can_list_vendor_admins(): void
    {
        $this->actingAsPlatformAdmin()->getJson('/api/admin/v1/vendor-admins')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_admin_can_show_a_vendor_admin(): void
    {
        $this->actingAsPlatformAdmin()
            ->getJson('/api/admin/v1/vendor-admins/'.$this->staffA->id)
            ->assertOk()
            ->assertJsonPath('data.id', $this->staffA->id);
    }

    public function test_admin_can_create_a_vendor_admin(): void
    {
        $response = $this->actingAsPlatformAdmin()
            ->postJson('/api/admin/v1/vendor-admins', $this->storePayload());

        $response->assertStatus(201)->assertJsonPath('success', true);
        $this->assertDatabaseHas('vendor_admins', ['email' => 'new-staff@example.test']);
    }

    public function test_admin_create_rejects_invalid_payload_with_422(): void
    {
        // Missing required fields.
        $response = $this->actingAsPlatformAdmin()
            ->postJson('/api/admin/v1/vendor-admins', ['name' => 'x']);

        $response->assertStatus(422)->assertJsonPath('statusCode', 422);
    }

    public function test_admin_show_on_missing_id_returns_404(): void
    {
        $this->actingAsPlatformAdmin()
            ->getJson('/api/admin/v1/vendor-admins/999999')
            ->assertNotFound();
    }

    public function test_admin_can_update_a_vendor_admin(): void
    {
        $response = $this->actingAsPlatformAdmin()
            ->putJson('/api/admin/v1/vendor-admins/'.$this->staffA->id, [
                'vendor_id' => $this->staffA->vendor_id,
                'name' => 'Updated Staff Name',
                'email' => $this->staffA->email,
                'phone' => $this->staffA->phone,
            ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertSame('Updated Staff Name', $this->staffA->fresh()->name);
    }

    // ---------------------------------------------------------------
    // Vendor portal surface (vendor-api) — vendor-identity scoping
    // ---------------------------------------------------------------

    public function test_vendor_portal_can_list_own_staff(): void
    {
        $response = $this->actingAs($this->vendorPortalAdminA(), 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff');

        $response->assertOk()->assertJsonPath('success', true);
    }

    public function test_vendor_portal_can_create_staff_for_own_vendor(): void
    {
        // The vendor-portal StoreRequest omits vendor_id (resolved from auth).
        $payload = [
            'role_id' => $this->roleA->id,
            'name' => 'Portal New Staff',
            'phone' => '+12025550606',
            'email' => 'portal-new@example.test',
            'password' => 'Sup3rSecret!1',
            'password_confirmation' => 'Sup3rSecret!1',
        ];

        $response = $this->actingAs($this->vendorPortalAdminA(), 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/vendor/v1/vendor-staff', $payload);

        $response->assertStatus(201)->assertJsonPath('success', true);
        $this->assertDatabaseHas('vendor_admins', [
            'email' => 'portal-new@example.test',
            'vendor_id' => $this->vendorA->id,
        ]);
    }

    /**
     * Cross-vendor access → 404, never 403 (anti-enumeration). A Vendor B admin
     * (with its own approved workspace) must not see Vendor A's staff.
     */
    public function test_vendor_portal_show_on_foreign_vendor_staff_returns_404(): void
    {
        $vendorBAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendorB->id,
            'role_id' => VendorRole::where('vendor_id', $this->vendorB->id)->first()->id,
            'name' => 'Vendor B Admin',
            'email' => 'vendor-b-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);
        $tenantB = Tenant::create([
            'code' => 'CRUD_TENANT_B',
            'email' => 'crud-tenant-b@example.test',
            'phone' => '+1000000604',
            'is_active' => 1,
        ]);
        TenantVendor::create([
            'tenant_id' => $tenantB->id,
            'vendor_id' => $this->vendorB->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        $response = $this->actingAs($vendorBAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $tenantB->id)
            ->getJson('/api/vendor/v1/vendor-staff/'.$this->staffA->id);

        $response->assertNotFound()->assertJsonPath('statusCode', 404);
    }

    public function test_staff_detail_omits_a_role_from_another_vendor(): void
    {
        $other = VendorRole::where('vendor_id', $this->vendorB->id)->firstOrFail();
        $this->staffA->forceFill(['role_id' => $other->id])->saveQuietly();

        $this->actingAs($this->vendorPortalAdminA(), 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff/'.$this->staffA->id)
            ->assertOk()->assertJsonPath('data.role', null)->assertJsonPath('data.role_id', null);
    }

    public function test_vendor_portal_show_on_own_staff_succeeds(): void
    {
        $response = $this->actingAs($this->vendorPortalAdminA(), 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff/'.$this->staffA->id);

        $response->assertOk()->assertJsonPath('data.id', $this->staffA->id);
        $response->assertJsonPath('data.role.id', $this->roleA->id);
    }

    /**
     * Build (or reuse) an authenticated Platform Admin with the super/all role
     * so every `permission:` key passes the admin CheckPermission gate.
     */
    private function actingAsPlatformAdmin(): self
    {
        $adminModel = Admin::withoutGlobalScopes()->first();

        if (! $adminModel) {
            $role = Role::create([
                'permission_type' => 'all',
                'permissions' => null,
            ]);

            $adminModel = Admin::create([
                'name' => 'Platform Admin',
                'email' => 'platform-admin@example.test',
                'password' => 'Sup3rSecret!1',
                'role_id' => $role->id,
                'is_active' => 1,
            ]);
        }

        return $this->actingAs($adminModel, 'admin-api');
    }

    public function test_export_worker_pins_the_vendor_and_rechecks_access_before_a_retry(): void
    {
        Storage::fake('local');
        $actor = $this->vendorPortalAdminA();
        VendorAdmin::factory()->forVendor($this->vendorB->id)->create();
        $job = VendorStaffExportJob::create([
            'public_id' => (string) Str::uuid(),
            'vendor_id' => $this->vendorA->id,
            'tenant_id' => $this->tenantA->id,
            'requester_id' => $actor->id,
            'status' => VendorExportJobStatus::QUEUED,
            'filters' => ['vendorId' => $this->vendorB->id],
            'chunk_size' => 1000,
            'expires_at' => now()->addDay(),
        ]);
        $worker = new ExportVendorAdminsJob($job->public_id);
        $lock = Cache::lock(ExportVendorAdminsJob::class.':'.$job->public_id, 60);
        $this->assertTrue($lock->get());
        try {
            app()->call([$worker, 'handle']);
            $this->assertSame(VendorExportJobStatus::QUEUED, $job->fresh()->status);
            Storage::disk('local')->assertMissing($job->artifactPath());
        } finally {
            $lock->release();
        }
        app()->call([$worker, 'handle']);
        $this->assertSame(VendorExportJobStatus::COMPLETED, $job->fresh()->status);
        $sheet = IOFactory::load(Storage::disk('local')->path($job->artifactPath()))->getActiveSheet();
        $this->assertSame(3, $sheet->getHighestDataRow());
        $this->assertSame($actor->email, $sheet->getCell('E2')->getValue());
        $this->assertSame($this->staffA->email, $sheet->getCell('E3')->getValue());

        $worker->failed(new \RuntimeException('late failure'));
        Storage::disk('local')->assertExists($job->artifactPath());

        $retry = $job->replicate()->fill(['public_id' => (string) Str::uuid(), 'status' => VendorExportJobStatus::PROCESSING]);
        $retry->save();
        $actor->update(['is_active' => 0]);
        app()->call([new ExportVendorAdminsJob($retry->public_id), 'handle']);
        $this->assertSame(VendorExportJobStatus::FAILED, $retry->fresh()->status);
        Storage::disk('local')->assertMissing($retry->artifactPath());
    }

    public function test_export_omits_and_cannot_filter_on_a_foreign_vendor_role(): void
    {
        $foreignRole = VendorRole::where('vendor_id', $this->vendorB->id)->firstOrFail();
        $this->staffA->update(['role_id' => $foreignRole->id]);
        $filters = ['vendorId' => $this->vendorA->id];
        $export = new VendorAdminsExport($filters);
        $this->assertNull($export->map($export->query()->findOrFail($this->staffA->id))[2]);
        $filtered = new VendorAdminsExport($filters + ['roleId' => $foreignRole->id]);
        $this->assertFalse($filtered->query()->exists());
    }

    public function test_invitation_list_never_resolves_a_foreign_role_through_the_search_or_role_filter(): void
    {
        $foreign = VendorRole::where('vendor_id', $this->vendorB->id)->firstOrFail();
        $foreign->translateOrNew('en')->name = 'Foreign Role';
        $foreign->save();
        VendorAdminInvite::create([
            'vendor_id' => $this->vendorA->id, 'role_id' => $foreign->id,
            'email' => 'new-invite@example.test', 'token_hash' => hash('sha256', 'legacy'),
        ]);

        $this->actingAs($this->vendorPortalAdminA(), 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $path = '/api/vendor/v1/vendor-staff/invites';
        $this->getJson($path)->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.data.0.role_id', null);
        $this->getJson($path.'?roleId='.$foreign->id)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson($path.'?search=Foreign%20Role')->assertOk()->assertJsonPath('data.pagination.total', 0);
    }
}
