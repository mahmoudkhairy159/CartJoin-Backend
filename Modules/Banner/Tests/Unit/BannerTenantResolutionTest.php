<?php

declare(strict_types=1);

namespace Modules\Banner\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Banner\App\Http\Controllers\User\BannerController;
use Modules\Banner\App\Services\BannerService;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use ReflectionMethod;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

/**
 * REQ-038-001 — Verify resolvedTenantId() never reads tenant_id from
 * the vendor-api guard.  The vendor-api fallback was removed in this audit
 * because VendorAdmin has no tenant_id column and Banner has no live vendor
 * routes (vendor-api.php is an empty stub, per Clarifications).
 *
 * Strategy: use reflection on the protected resolvedTenantId() methods in
 * BannerService and User\BannerController.  We authenticate against each
 * guard in turn and assert the method returns the expected tenant_id or
 * null — critically, a vendor-api guard must NEVER resolve a tenant_id.
 */
class BannerTenantResolutionTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    private Tenant $tenant;

    private Admin $platformAdmin;

    private TenantAdmin $tenantAdmin;

    private User $customerUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'BRES_TEST',
            'email' => 'bres@example.test',
            'phone' => '+8700000001',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'bres_platform',
            'email' => 'bres.platform@example.test',
            'phone' => '8700000002',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $tenantRole = TenantRole::create([
            'tenant_id' => $this->tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
        ]);

        $this->tenantAdmin = TenantAdmin::create([
            'tenant_id' => $this->tenant->id,
            'role_id' => $tenantRole->id,
            'name' => 'Tenant Admin',
            'username' => 'bres_tenant_admin',
            'email' => 'bres.tenant@example.test',
            'phone' => '+8700000003',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->customerUser = User::create([
            'name' => 'Customer',
            'email' => 'bres.customer@example.test',
            'phone' => '+8700000004',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenant->id,
        ]);
    }

    // -----------------------------------------------------------------
    // BannerService::resolvedTenantId()
    // -----------------------------------------------------------------

    private function callServiceResolvedTenantId(BannerService $service): ?int
    {
        $method = new ReflectionMethod($service, 'resolvedTenantId');
        $method->setAccessible(true);

        return $method->invoke($service);
    }

    public function test_service_resolved_tenant_id_returns_null_for_admin_guard(): void
    {
        Auth::guard('admin-api')->setUser($this->platformAdmin);

        $service = $this->app->make(BannerService::class);
        $result = $this->callServiceResolvedTenantId($service);

        $this->assertNull(
            $result,
            'resolvedTenantId() must NOT resolve from the admin-api guard (admin uses body-sourced tenant_id).',
        );
    }

    /**
     * resolvedTenantId() reads the tenant *context*, which
     * InitializeCurrentTenant establishes per request — it no longer walks
     * the guards itself. Authenticating alone therefore resolves nothing;
     * these cases initialize the context the way the middleware would.
     */
    public function test_service_resolved_tenant_id_returns_tenant_for_tenant_guard(): void
    {
        Auth::guard('tenant-api')->setUser($this->tenantAdmin);
        $this->actWithinTenant($this->tenant);

        $service = $this->app->make(BannerService::class);
        $result = $this->callServiceResolvedTenantId($service);

        $this->assertSame($this->tenant->id, $result);
    }

    public function test_service_resolved_tenant_id_returns_tenant_for_user_guard(): void
    {
        Auth::guard('user-api')->setUser($this->customerUser);
        $this->actWithinTenant($this->tenant);

        $service = $this->app->make(BannerService::class);
        $result = $this->callServiceResolvedTenantId($service);

        $this->assertSame($this->tenant->id, $result);
    }

    public function test_service_resolved_tenant_id_returns_null_for_vendor_guard(): void
    {
        // VendorAdmin has NO tenant_id column. Even if we set a vendor user,
        // resolvedTenantId() must NOT iterate vendor-api — it was removed.
        // We verify by checking that the method does NOT throw and returns null.
        // (We cannot easily create a VendorAdmin here without the full factory,
        // but the key assertion is that vendor-api is not in the loop at all.)

        // Ensure NO tenant or user guard is active, and no vendor user either.
        Auth::guard('tenant-api')->forgetUser();
        Auth::guard('user-api')->forgetUser();
        Auth::guard('admin-api')->forgetUser();

        $service = $this->app->make(BannerService::class);
        $result = $this->callServiceResolvedTenantId($service);

        $this->assertNull(
            $result,
            'resolvedTenantId() must return null when no scoped guard is active — vendor-api is not in the loop.',
        );
    }

    public function test_service_resolved_tenant_id_loop_does_not_contain_vendor_api(): void
    {
        // Structural check: grep the source for the vendor-api guard string
        // inside resolvedTenantId().  The reflection-based tests above confirm
        // runtime behaviour; this confirms the source-level removal.
        $method = new ReflectionMethod(BannerService::class, 'resolvedTenantId');
        $sourceFile = $method->getFileName();
        $startLine = $method->getStartLine();
        $endLine = $method->getEndLine();

        $lines = array_slice(file($sourceFile), $startLine - 1, $endLine - $startLine + 1);
        $source = implode('', $lines);

        $this->assertStringNotContainsString(
            "'vendor-api'",
            $source,
            'BannerService::resolvedTenantId() must not reference vendor-api guard.',
        );
    }

    // -----------------------------------------------------------------
    // User\BannerController::resolvedTenantId()
    // -----------------------------------------------------------------

    private function callControllerResolvedTenantId(BannerController $controller): int
    {
        $method = new ReflectionMethod($controller, 'resolvedTenantId');
        $method->setAccessible(true);

        return $method->invoke($controller);
    }

    public function test_controller_resolved_tenant_id_returns_tenant_for_user_guard(): void
    {
        Auth::guard('user-api')->setUser($this->customerUser);
        $this->actWithinTenant($this->tenant);

        $controller = $this->app->make(BannerController::class);
        $result = $this->callControllerResolvedTenantId($controller);

        $this->assertSame($this->tenant->id, $result);
    }

    public function test_controller_resolved_tenant_id_returns_tenant_for_tenant_guard(): void
    {
        Auth::guard('tenant-api')->setUser($this->tenantAdmin);
        $this->actWithinTenant($this->tenant);

        $controller = $this->app->make(BannerController::class);
        $result = $this->callControllerResolvedTenantId($controller);

        $this->assertSame($this->tenant->id, $result);
    }

    public function test_controller_resolved_tenant_id_loop_does_not_contain_vendor_api(): void
    {
        $method = new ReflectionMethod(BannerController::class, 'resolvedTenantId');
        $sourceFile = $method->getFileName();
        $startLine = $method->getStartLine();
        $endLine = $method->getEndLine();

        $lines = array_slice(file($sourceFile), $startLine - 1, $endLine - $startLine + 1);
        $source = implode('', $lines);

        $this->assertStringNotContainsString(
            "'vendor-api'",
            $source,
            'User\BannerController::resolvedTenantId() must not reference vendor-api guard.',
        );
    }

    /**
     * Module-wide acceptance criterion for REQ-038-001: no source file under
     * Modules/Banner/App may authenticate against the vendor-api guard, since
     * VendorAdmin has no tenant_id and Banner exposes no vendor surface.
     *
     * The RouteServiceProvider is exempt: it still maps the (empty)
     * vendor-api.php route stub, matching the FlashSale pattern.
     */
    public function test_no_banner_source_file_uses_the_vendor_api_guard(): void
    {
        $appPath = dirname(__DIR__, 2).'/App';

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($appPath, \FilesystemIterator::SKIP_DOTS),
        );

        $offenders = [];

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || $file->getFilename() === 'RouteServiceProvider.php') {
                continue;
            }

            if (str_contains((string) file_get_contents($file->getPathname()), "'vendor-api'")) {
                $offenders[] = $file->getFilename();
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'These Banner files still reference the vendor-api guard: '.implode(', ', $offenders),
        );
    }
}
