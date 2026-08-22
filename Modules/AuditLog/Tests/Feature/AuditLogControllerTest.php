<?php

declare(strict_types=1);

namespace Modules\AuditLog\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class AuditLogControllerTest extends TestCase
{
    public function test_audit_log_has_no_customer_or_write_routes(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains($route->uri(), 'audit-logs'));

        self::assertTrue($routes->isNotEmpty());
        self::assertFalse($routes->contains(fn ($route): bool => in_array('POST', $route->methods())));
        self::assertFalse($routes->contains(fn ($route): bool => in_array('PUT', $route->methods())));
        self::assertFalse($routes->contains(fn ($route): bool => in_array('PATCH', $route->methods())));
        self::assertFalse($routes->contains(fn ($route): bool => in_array('DELETE', $route->methods())));
        self::assertFalse($routes->contains(fn ($route): bool => str_starts_with($route->uri(), 'api/user')));
    }
}
