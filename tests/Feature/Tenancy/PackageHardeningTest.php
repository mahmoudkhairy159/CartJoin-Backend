<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class PackageHardeningTest extends TestCase
{
    public function test_unused_package_surface_is_disabled(): void
    {
        self::assertSame([], config('tenancy.bootstrappers'));
        self::assertFalse(config('tenancy.routes'));
        self::assertNull(config('tenancy.id_generator'));
        self::assertSame([], config('tenancy.features'));
        self::assertSame([], config('tenancy.database.managers'));
        self::assertFileDoesNotExist(base_path('routes/tenant.php'));
        self::assertFileDoesNotExist(base_path('database/migrations/2019_09_15_000010_create_tenants_table.php'));
        self::assertFileDoesNotExist(base_path('database/migrations/2019_09_15_000020_create_domains_table.php'));

        foreach (Route::getRoutes() as $route) {
            self::assertFalse(str_starts_with((string) $route->getName(), 'stancl.tenancy.'));
        }
    }
}
