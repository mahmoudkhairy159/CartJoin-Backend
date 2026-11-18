<?php

declare(strict_types=1);

namespace Modules\Area\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * REQ-023-002 / REQ-023-003 / US2 — ACL structural compliance regression guard.
 *
 * Constitution Principle IV (Layered Guards and RBAC) requires every module
 * exposing a tenant or vendor surface to ship config/tenant_acl.php and
 * config/vendor_acl.php. Area exposes both surfaces, so these files are added
 * as a STRUCTURAL compliance fix only — per spec, no new permission middleware
 * is wired to any existing read-only Tenant/Vendor route in this audit, so
 * their behavior is unchanged before/after.
 *
 * This test pins that contract so a future change cannot silently regress it:
 *   1. tenant_acl / vendor_acl merge into the platform config with the
 *      expected countries/states/cities groups.
 *   2. No tenant-api or vendor-api Area route carries a permission/
 *      tenantPermission middleware — i.e. the new config files did not, and
 *      cannot accidentally, gate the existing read endpoints.
 */
class AreaAclRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_acl_and_vendor_acl_configs_are_merged_with_expected_groups(): void
    {
        // tenant_acl — structural mirror of acl.php (read '.show' keys only).
        // NOTE the config key is 'tenant-acl' (hyphen): that is what
        // App\Helpers\Core::getTenantACL() reads and what every other
        // tenant-facing module merges into. Merging into 'tenant_acl' makes the
        // group invisible to the platform permission catalog.
        $this->assertNotNull(config('tenant-acl.countries'), 'tenant-acl.countries group missing.');
        $this->assertNotNull(config('tenant-acl.states'), 'tenant-acl.states group missing.');
        $this->assertNotNull(config('tenant-acl.cities'), 'tenant-acl.cities group missing.');
        $this->assertContains(
            'countries.show',
            collect(config('tenant-acl.countries.permissions'))->pluck('key')->toArray()
        );

        // vendor_acl — mirrors acl.php shape; vendor keys use the platform's
        // 'vendor.{resource}.{action}' convention (see Core/vendor_acl.php).
        $this->assertNotNull(config('vendor-acl.countries'), 'vendor-acl.countries group missing.');
        $this->assertNotNull(config('vendor-acl.states'), 'vendor-acl.states group missing.');
        $this->assertNotNull(config('vendor-acl.cities'), 'vendor-acl.cities group missing.');
        $this->assertContains(
            'vendor.countries.show',
            collect(config('vendor-acl.countries.permissions'))->pluck('key')->toArray()
        );
    }

    /**
     * Merging into the right config key is only half the contract: the groups
     * must actually come back out of the platform permission catalog that the
     * admin UI renders, with their labels translated rather than echoed as raw
     * `area::app.…` keys (which is what happens when a lang entry is missing).
     */
    public function test_area_groups_surface_in_the_platform_permission_catalogs_with_translated_labels(): void
    {
        foreach ([core()->getTenantACL(), core()->getVendorACL()] as $catalog) {
            foreach (['countries', 'states', 'cities'] as $group) {
                $this->assertArrayHasKey($group, $catalog, "Area's '$group' group is missing from the permission catalog.");

                $this->assertStringNotContainsString(
                    'area::app.',
                    $catalog[$group]['name'],
                    "Group label for '$group' did not resolve to a translation."
                );

                foreach ($catalog[$group]['permissions'] as $permission) {
                    $this->assertStringNotContainsString(
                        'area::app.',
                        $permission['name'],
                        "Permission label '{$permission['key']}' did not resolve to a translation."
                    );
                }
            }
        }
    }

    public function test_no_tenant_or_vendor_area_route_carries_permission_middleware(): void
    {
        // The spec's invariant: REQ-023-002/003 add config files only; existing
        // Tenant/Vendor read endpoints keep their pre-audit behavior (auth-only,
        // no permission gating). Asserting no permission*/tenantPermission*
        // middleware is attached to any tenant-api/vendor-api Area route pins
        // that zero-behavior-change outcome.
        $guardedRoutes = [];
        $permissionMiddlewarePattern = '/^(permission|tenantPermission|vendorPermission)(:|$)/';

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! preg_match('#^api/(tenant|vendor)/v1/area#', $uri)) {
                continue;
            }

            foreach ($route->gatherMiddleware() as $middleware) {
                $name = is_string($middleware) ? $middleware : '';
                if (preg_match($permissionMiddlewarePattern, $name)) {
                    $guardedRoutes[] = "$uri [$name]";
                }
            }
        }

        $this->assertSame(
            [],
            $guardedRoutes,
            'Tenant/Vendor Area routes must remain auth-only (no permission middleware). '
            .'Offending routes: '.implode(', ', $guardedRoutes)
        );
    }
}
