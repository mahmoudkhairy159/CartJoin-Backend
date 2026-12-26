<?php

declare(strict_types=1);

namespace Modules\Tenant\Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Enums\TenantBranchExportJobStatus;
use Modules\Tenant\App\Enums\TenantBranchExportJobType;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Exports\TenantBranchesExport;
use Modules\Tenant\App\Jobs\GenerateTenantBranchesExportJob;
use Modules\Tenant\App\Models\BranchAddress;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\Tenant\App\Models\TenantBranchExportJob;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * REQ-027-002 / 003 / 004 / 006 / 007 — baseline feature-test coverage for
 * the Tenant module's TenantBranch entity, across the admin, tenant
 * self-service, and public surfaces.
 *
 * Pins the four compliance fixes from the 027-tenant-audit:
 *  - US2: the dead `dealer-platform/tenants` routes are gone (404, not 500).
 *  - US3/BUG-001: public branch browsing resolves its tenant from canonical
 *    storefront context (never a query selector); cross-tenant branch access
 *    returns 404 and the endpoint never requires authentication.
 *  - US4: branch update resolves the route {id} via $this->route('id')
 *    instead of request('id'); the update succeeds (no unhandled exception).
 *  - US6: branch admin endpoints use `tenant-branches.*` permission keys.
 */
class TenantBranchControllerTest extends TestCase
{
    use RefreshDatabase;

    private Admin $superAdmin;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $this->role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);

        $this->superAdmin = Admin::create([
            'name' => 'Platform Super Admin',
            'username' => 'platform_super_admin',
            'email' => 'super@example.test',
            'phone' => '+2000000000',
            'password' => 'Secret-1!',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        config(['tenancy.enabled' => true]);
    }

    // ------------------------------------------------------------------
    // US2 — the dead dealer-platform routes are removed (404, not 500)
    // ------------------------------------------------------------------

    public function test_removed_dealer_platform_list_route_returns_404(): void
    {
        $this->getJson('/api/tenant/v1/dealer-platform/tenants')->assertNotFound();
    }

    public function test_removed_dealer_platform_show_route_returns_404(): void
    {
        $this->getJson('/api/tenant/v1/dealer-platform/tenants/1')->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Admin surface — branch CRUD (tenant-branches.* keys, US6)
    // ------------------------------------------------------------------

    public function test_admin_branch_index_unauthenticated_is_rejected(): void
    {
        $this->getJson('/api/admin/v1/tenant-branches')->assertUnauthorized();
    }

    public function test_admin_branch_index_requires_tenant_branches_show(): void
    {
        // A custom-role admin with NO permission keys is denied by the
        // tenant-branches.show middleware (US6 — separate from tenants.*).
        $denied = $this->deniedAdmin();

        $response = $this->actingAs($denied, 'admin-api')->getJson('/api/admin/v1/tenant-branches');

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    public function test_admin_branch_index_with_permission_returns_200(): void
    {
        $tenant = $this->createTenant('Branch Tenant', '+2010000010', 'branch@example.test');
        $branch = $this->createBranch($tenant, 'Listed Branch');

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/tenant-branches');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        // The collection owns a nested data + pagination envelope.
        $this->assertSame($branch->id, $response->json('data.data.0.id'));
        $this->assertSame($tenant->id, $response->json('data.data.0.tenant_id'));
    }

    public function test_admin_branch_store_creates_branch_and_returns_201(): void
    {
        $tenant = $this->createTenant('Store Branch Tenant', '+2010000011', 'store-branch@example.test');

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/tenant-branches', [
                'tenant_id' => $tenant->id,
                'en' => ['name' => 'Main Branch'],
                'ar' => ['name' => 'الفرع الرئيسي'],
                'address' => [
                    'en' => ['address' => '123 Main St'],
                    'ar' => ['address' => '١٢٣ الشارع الرئيسي'],
                    'latitude' => 30.0444,
                    'longitude' => 31.2357,
                ],
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('statusCode', 201);
        $this->assertDatabaseHas('tenant_branches', ['tenant_id' => $tenant->id]);
    }

    public function test_admin_branch_show_on_missing_id_returns_404(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/tenant-branches/999999');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    // ------------------------------------------------------------------
    // US4 — admin branch update resolves route {id} correctly (no exception)
    // ------------------------------------------------------------------

    public function test_admin_branch_update_succeeds_without_throwing(): void
    {
        $tenant = $this->createTenant('Update Branch Tenant', '+2010000012', 'update-branch@example.test');
        $branch = $this->createBranch($tenant, 'Original Branch');

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->putJson('/api/admin/v1/tenant-branches/'.$branch->id, [
                'en' => ['name' => 'Renamed Branch'],
                'ar' => ['name' => 'الفرع بالاسم الجديد'],
                'address' => [
                    'en' => ['address' => '456 New Rd'],
                    'ar' => ['address' => '٤٥٦ الطريق الجديد'],
                    'latitude' => 30.05,
                    'longitude' => 31.24,
                ],
            ]);

        // Before US4 this threw an unhandled ModelNotFoundException because
        // request('id') returned null on a PUT path segment.
        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('statusCode', 200);
    }

    // ------------------------------------------------------------------
    // Tenant surface — own-tenant branch CRUD (scoped to acting tenant)
    // ------------------------------------------------------------------

    public function test_tenant_branch_index_uses_the_session_scope_and_validates_filters(): void
    {
        [$ownTenant, $otherTenant] = $this->twoTenants();
        $branch = $this->createBranch($ownTenant, 'Local');
        $this->createBranch($otherTenant, 'Other');
        $url = '/api/tenant/v1/tenant-branches';
        $this->getJson($url.'?status=-1')->assertUnauthorized();
        $this->actingAs($this->tenantAdminFor($ownTenant), 'tenant-api');
        $this->getJson($url.'?status=-1&search[]=a')->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'search'])->assertJsonPath('statusCode', 422);
        $this->getJson($url.'?tenant_id='.$otherTenant->id)->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $branch->id);
    }

    public function test_tenant_branch_show_scoped_to_own_tenant(): void
    {
        [$ownTenant, $otherTenant] = $this->twoTenants();
        $ownBranch = $this->createBranch($ownTenant, 'Own Branch');
        $otherBranch = $this->createBranch($otherTenant, 'Other Branch');
        $admin = $this->tenantAdminFor($ownTenant);

        // Own branch resolves
        $own = $this->actingAs($admin, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-branches/'.$ownBranch->id);
        $own->assertOk();
        $own->assertJsonPath('data.id', $ownBranch->id);

        // Cross-tenant branch resolves to 404 (tenant isolation, not 403)
        $cross = $this->actingAs($admin, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-branches/'.$otherBranch->id);
        $cross->assertNotFound();
        $cross->assertJsonPath('statusCode', 404);
    }

    public function test_tenant_branch_update_scoped_to_own_tenant(): void
    {
        [$ownTenant, $otherTenant] = $this->twoTenants();
        $ownBranch = $this->createBranch($ownTenant, 'Own Updatable');
        $otherBranch = $this->createBranch($otherTenant, 'Other Updatable');
        $admin = $this->tenantAdminFor($ownTenant);

        // Own branch update succeeds (also covers US4 on the tenant guard)
        $own = $this->actingAs($admin, 'tenant-api')
            ->putJson('/api/tenant/v1/tenant-branches/'.$ownBranch->id, [
                'en' => ['name' => 'Renamed Own'],
                'ar' => ['name' => 'الفرع الخاص بالاسم الجديد'],
                'address' => [
                    'en' => ['address' => 'Own Rd'],
                    'ar' => ['address' => 'طريق الفرع الخاص'],
                    'latitude' => 30.0,
                    'longitude' => 31.0,
                ],
            ]);
        $own->assertOk();

        // Cross-tenant branch update resolves to 404
        $cross = $this->actingAs($admin, 'tenant-api')
            ->putJson('/api/tenant/v1/tenant-branches/'.$otherBranch->id, [
                'en' => ['name' => 'Hijacked'],
                'ar' => ['name' => 'محاولة استيلاء'],
                'address' => [
                    'en' => ['address' => 'Hijack Rd'],
                    'ar' => ['address' => 'طريق محاولة الاستيلاء'],
                    'latitude' => 30.0,
                    'longitude' => 31.0,
                ],
            ]);
        $cross->assertNotFound();
    }

    // ------------------------------------------------------------------
    // BUG-001 — public branch browsing resolves its tenant from canonical
    // storefront context (never a query selector), works for both guests
    // and authenticated customers, and behaves consistently whether the
    // tenancy package is enabled or in its default-off emergency-rollback
    // state.
    // ------------------------------------------------------------------

    public function test_public_branch_index_with_tenancy_disabled_returns_404(): void
    {
        config(['tenancy.enabled' => false]);

        // Default repository config (TENANCY_PACKAGE_ENABLED unset): the
        // context is never initialized, so the endpoint 404s rather than the
        // pre-fix 422 (never distinguishable from "not found").
        $this->createTenant('Disabled Tenancy Tenant', '+2010000082', 'disabled-tenancy@example.test');

        $this->getJson('/api/user/v1/tenant-branches')
            ->assertNotFound()
            ->assertJsonPath('statusCode', 404);
    }

    public function test_public_branch_index_guest_resolves_tenant_from_header_without_auth(): void
    {
        config(['tenancy.enabled' => true]);
        [$ownTenant, $otherTenant] = $this->twoTenants();
        $ownBranch = $this->createBranch($ownTenant, 'Own Public Branch');
        $draft = $this->createBranch($ownTenant, 'Private Draft Branch', TenantBranchStatus::DRAFT);
        $otherBranch = $this->createBranch($otherTenant, 'Other Public Branch');

        // No auth token at all — guests are never required to authenticate.
        $response = $this->withHeader('X-Tenant-ID', (string) $ownTenant->id)
            ->getJson('/api/user/v1/tenant-branches');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $rows = $response->json('data.data');
        $this->assertCount(1, $rows);
        $this->assertSame([$ownBranch->id], collect($rows)->pluck('id')->all());
        $this->assertNotContains($draft->id, collect($rows)->pluck('id')->all());
        $this->assertNotContains($otherBranch->id, collect($rows)->pluck('id')->all());
        // Internal tenant_id is never exposed on the public resource.
        $this->assertArrayNotHasKey('tenant_id', $rows[0]);
    }

    public function test_public_branch_index_scopes_to_authenticated_customers_tenant(): void
    {
        config(['tenancy.enabled' => true]);
        [$ownTenant, $otherTenant] = $this->twoTenants();
        $ownBranch = $this->createBranch($ownTenant, 'Own Public Branch');
        $otherBranch = $this->createBranch($otherTenant, 'Other Public Branch');
        $user = $this->customerFor($ownTenant);

        $response = $this->actingAs($user, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $ownTenant->id)
            ->getJson('/api/user/v1/tenant-branches');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $rows = $response->json('data.data');
        $this->assertCount(1, $rows);
        $this->assertSame([$ownBranch->id], collect($rows)->pluck('id')->all());
        $this->assertNotContains($otherBranch->id, collect($rows)->pluck('id')->all());
    }

    public function test_public_branch_show_for_cross_tenant_branch_returns_404(): void
    {
        config(['tenancy.enabled' => true]);
        [$ownTenant, $otherTenant] = $this->twoTenants();
        $otherBranch = $this->createBranch($otherTenant, 'Foreign Branch');

        $response = $this->withHeader('X-Tenant-ID', (string) $ownTenant->id)
            ->getJson('/api/user/v1/tenant-branches/'.$otherBranch->id);

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_public_branch_show_for_own_tenant_branch_returns_200(): void
    {
        config(['tenancy.enabled' => true]);
        $tenant = $this->createTenant('Public Show Tenant', '+2010000090', 'pub-show@example.test');
        $branch = $this->createBranch($tenant, 'Public Show Branch');

        $response = $this->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/user/v1/tenant-branches/'.$branch->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $branch->id);
        $this->assertArrayNotHasKey('tenant_id', $response->json('data'));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function createTenant(string $name, string $phone, string $email, int $isActive = 1): Tenant
    {
        return Tenant::create([
            'name' => $name,
            'type' => 1,
            'is_active' => $isActive,
            'email' => $email,
            'phone' => $phone,
        ]);
    }

    /**
     * @return array{0: Tenant, 1: Tenant}
     */
    private function twoTenants(): array
    {
        return [
            $this->createTenant('Tenant A', '+2010000020', 'tenant-a@example.test'),
            $this->createTenant('Tenant B', '+2010000021', 'tenant-b@example.test'),
        ];
    }

    private function createBranch(Tenant $tenant, string $name, TenantBranchStatus $status = TenantBranchStatus::ACTIVE): TenantBranch
    {
        $branch = new TenantBranch([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'phone' => '+203000'.$tenant->id.'0',
            'email' => 'branch-'.$tenant->id.'@example.test',
        ]);
        $branch->status = $status;
        $branch->save();

        return $branch;
    }

    private function tenantAdminFor(Tenant $tenant): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);

        return TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => 'Tenant Admin '.$tenant->id,
            'username' => 'tenant_admin_'.$tenant->id,
            'email' => 'admin-'.$tenant->id.'@example.test',
            'phone' => '+20200'.$tenant->id.'0001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);
    }

    private function customerFor(Tenant $tenant): User
    {
        return User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Customer '.$tenant->id,
            'username' => 'customer_'.$tenant->id,
            'email' => 'customer-'.$tenant->id.'@example.test',
            'phone' => '+20400'.$tenant->id.'0001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);
    }

    private function deniedAdmin(): Admin
    {
        $restricted = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => [],
        ]);

        return Admin::create([
            'name' => 'No Permission Admin',
            'username' => 'no_perm_admin',
            'email' => 'noperm@example.test',
            'phone' => '+2020000000',
            'password' => 'Sup3rSecret!3',
            'role_id' => $restricted->id,
            'is_active' => 1,
        ]);
    }

    public function test_worker_exports_only_the_authorized_branch_snapshot_without_an_http_session(): void
    {
        Storage::fake('local');
        config(['tenant.export_disk' => 'local']);
        $tenant = Tenant::factory()->create();
        $tenant->translateOrNew('en')->name = 'North Store';
        $tenant->translateOrNew('en')->slug = 'north-store';
        $tenant->save();
        foreach ([$tenant, Tenant::factory()->create()] as $owner) {
            TenantBranch::create([
                'tenant_id' => $owner->id, 'email' => "branch{$owner->id}@example.test",
                'phone' => '+20100000'.$owner->id, 'en' => ['name' => 'Main Branch', 'slug' => 'main-'.$owner->id],
            ]);
        }
        $job = TenantBranchExportJob::create([
            'public_id' => (string) Str::uuid(), 'type' => TenantBranchExportJobType::EXPORT,
            'status' => TenantBranchExportJobStatus::QUEUED, 'requester_id' => $this->superAdmin->id,
            'filters_snapshot' => ['tenantId' => $tenant->id], 'requested_at' => now(),
        ]);
        (new GenerateTenantBranchesExportJob($job->public_id))->handle();
        self::assertSame(1, $job->refresh()->row_count);
        $sheet = IOFactory::load(Storage::disk('local')->path($job->file_path))->getActiveSheet();
        self::assertSame(2, $sheet->getHighestDataRow());
        self::assertSame('North Store', $sheet->getCell('C2')->getValue());
        self::assertSame('Main Branch', $sheet->getCell('F2')->getValue());
    }

    public function test_branch_worker_cannot_reuse_a_revoked_administrator(): void
    {
        $job = TenantBranchExportJob::create([
            'public_id' => (string) Str::uuid(), 'type' => TenantBranchExportJobType::EXPORT,
            'status' => TenantBranchExportJobStatus::PROCESSING, 'requester_id' => $this->superAdmin->id,
            'requested_at' => now(),
        ]);
        $this->superAdmin->update(['is_active' => 0]);
        $this->expectException(AuthorizationException::class);
        (new TenantBranchesExport($job->public_id))->query();
    }

    public function test_a_rejected_export_completion_removes_its_private_workbook(): void
    {
        Storage::fake('local');
        config(['tenant.export_disk' => 'local']);
        $job = TenantBranchExportJob::create([
            'public_id' => (string) Str::uuid(), 'type' => TenantBranchExportJobType::EXPORT,
            'status' => TenantBranchExportJobStatus::QUEUED, 'requester_id' => $this->superAdmin->id,
            'requested_at' => now(),
        ]);
        TenantBranchExportJob::updating(static fn ($row) => $row->status !== TenantBranchExportJobStatus::COMPLETED);
        try {
            (new GenerateTenantBranchesExportJob($job->public_id))->handle();
            self::fail('Completion must abort.');
        } catch (\RuntimeException $e) {
            self::assertSame('Unable to persist spreadsheet progress.', $e->getMessage());
        }
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_rejected_address_aborts_the_branch_insert(): void
    {
        BranchAddress::creating(static fn () => false);
        $tenant = $this->createTenant('Store Branch Tenant', '+2010000011', 'store-branch@example.test');

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/tenant-branches', [
                'tenant_id' => $tenant->id,
                'en' => ['name' => 'Main Branch'],
                'ar' => ['name' => 'الفرع الرئيسي'],
                'address' => [
                    'en' => ['address' => '123 Main St'],
                    'ar' => ['address' => '١٢٣ الشارع الرئيسي'],
                    'latitude' => 30.0444,
                    'longitude' => 31.2357,
                ],
            ]);

        $response->assertServerError();
        $this->assertDatabaseMissing('tenant_branches', ['tenant_id' => $tenant->id]);
    }

    public function test_rejected_branch_transition_does_not_publish_an_audit_success(): void
    {
        [$tenant] = $this->twoTenants();
        $branch = $this->createBranch($tenant, 'Main');
        TenantBranch::updating(static fn () => false);
        try {
            app(TenantBranchServiceInterface::class)->transition($branch->id, $tenant->id, [
                'status' => TenantBranchStatus::ACTIVE->value, 'is_pickup_point' => true, 'reason' => 'Enable pickup',
            ], $this->superAdmin);
            self::fail('Could not record a cancelled transition.');
        } catch (\RuntimeException $e) {
            self::assertSame('Branch transition was not persisted.', $e->getMessage());
        }
        self::assertFalse((bool) $branch->refresh()->is_pickup_point);
    }

    public function test_rejected_branch_deletion_does_not_record_the_branch_as_deleted(): void
    {
        [$tenant] = $this->twoTenants();
        $branch = $this->createBranch($tenant, 'Unused', TenantBranchStatus::DRAFT);
        $this->actingAs($this->tenantAdminFor($tenant), 'tenant-api');
        $url = '/api/tenant/v1/tenant-branches/'.$branch->id;
        $event = ['tenant_id' => $tenant->id, 'subject_id' => $branch->id, 'event' => 'tenant_branch.deleted'];

        $dispatcher = TenantBranch::getEventDispatcher();
        TenantBranch::setEventDispatcher(clone $dispatcher);
        TenantBranch::deleting(static fn () => false);
        try {
            $this->deleteJson($url)->assertStatus(400)->assertJsonPath('success', false);
        } finally {
            TenantBranch::setEventDispatcher($dispatcher);
        }
        $this->assertModelExists($branch);
        $this->assertDatabaseMissing('audit_logs', $event);

        $this->deleteJson($url)->assertOk();
        $this->assertModelMissing($branch);
        $this->assertDatabaseHas('audit_logs', $event);
    }
}
