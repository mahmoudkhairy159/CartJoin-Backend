<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Tests\TestCase;

final class VendorRouteCoverageTest extends TestCase
{
    private const INTENTIONALLY_UNSCOPED = ['Area', 'Auth', 'Currency'];

    public function test_each_real_vendor_route_group_is_scoped_or_explicitly_global(): void
    {
        foreach (glob(base_path('Modules/*/routes/vendor-api.php')) ?: [] as $routeFile) {
            $routes = (string) file_get_contents($routeFile);
            if (! str_contains($routes, 'Route::')) {
                continue;
            }

            $module = basename(dirname(dirname($routeFile)));
            $source = $routes;
            foreach (glob(base_path("Modules/{$module}/App/Providers/*ServiceProvider.php")) ?: [] as $provider) {
                $source .= (string) file_get_contents($provider);
            }

            self::assertTrue(
                str_contains($source, 'vendorWorkspace')
                    || str_contains($source, 'ResolveVendorTenantMiddleware')
                    || in_array($module, self::INTENTIONALLY_UNSCOPED, true),
                "Vendor routes for {$module} have no workspace declaration.",
            );
        }
    }
}
