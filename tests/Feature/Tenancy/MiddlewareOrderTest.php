<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Http\Middleware\InitializeCurrentTenant;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;
use Tests\TestCase;

final class MiddlewareOrderTest extends TestCase
{
    public function test_tenant_context_priority_is_between_authentication_and_bindings(): void
    {
        $this->app->make(Kernel::class);
        $priority = app(Router::class)->middlewarePriority;
        $auth = array_search(AuthenticatesRequests::class, $priority, true);
        $workspace = array_search(ResolveVendorTenantMiddleware::class, $priority, true);
        $tenant = array_search(InitializeCurrentTenant::class, $priority, true);
        $bindings = array_search(SubstituteBindings::class, $priority, true);

        self::assertIsInt($auth);
        self::assertIsInt($workspace);
        self::assertIsInt($tenant);
        self::assertIsInt($bindings);
        self::assertLessThan($workspace, $auth);
        self::assertLessThan($tenant, $workspace);
        self::assertLessThan($bindings, $tenant);
    }
}
