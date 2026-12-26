<?php

declare(strict_types=1);

namespace Modules\AuditLog\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Modules\AuditLog\App\Http\Controllers\QueueAuditExportController;
use Tests\TestCase;

final class AuditLogControllerTest extends TestCase
{
    public function test_only_admin_and_tenant_read_routes_and_authorized_export_requests_are_exposed(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_contains($route->uri(), 'audit-logs'));

        $endpoints = [
            'index' => ['', 'show'],
            'show' => ['/{id}', 'show'],
            'export' => ['/export', 'export'],
            'queue-export' => ['/export', 'export'],
        ];
        $surfaces = ['admin' => 'permission', 'tenant' => 'tenantPermission'];
        self::assertCount(count($endpoints) * count($surfaces), $routes);

        foreach ($surfaces as $surface => $permission) {
            $guard = $surface.'-api';
            foreach ($endpoints as $action => [$suffix, $ability]) {
                $name = $guard.'.audit-logs.'.$action;
                $route = $routes->sole(fn ($route): bool => $route->getName() === $name);
                self::assertSame("api/{$surface}/v1/audit-logs".$suffix, $route->uri());
                $middleware = $route->gatherMiddleware();
                self::assertContains('auth:'.$guard, $middleware);
                self::assertContains($permission.':audit-logs.'.$ability, $middleware);

                if ($action === 'queue-export') {
                    self::assertSame(['POST'], $route->methods());
                    self::assertSame(QueueAuditExportController::class, $route->getControllerClass());
                    self::assertSame($guard, $route->defaults['audit_export_guard']);
                    self::assertContains($permission.':reports.export', $middleware);
                } else {
                    self::assertSame(['GET', 'HEAD'], $route->methods());
                }
            }
        }
    }
}
