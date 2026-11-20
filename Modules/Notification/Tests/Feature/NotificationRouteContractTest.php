<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class NotificationRouteContractTest extends TestCase
{
    public function test_each_notification_inbox_uses_its_own_guard(): void
    {
        foreach (['admin', 'tenant', 'user', 'vendor'] as $surface) {
            $route = Route::getRoutes()->getByName($surface.'-api.notifications.index');

            $this->assertNotNull($route);
            $this->assertSame("api/{$surface}/v1/notifications", $route->uri());
            $this->assertContains('GET', $route->methods());
            $this->assertContains('auth:'.$surface.'-api', $route->gatherMiddleware());
        }
    }

    public function test_vendor_topics_use_the_vendor_guard(): void
    {
        $route = Route::getRoutes()->getByName('vendor-api.notifications.topics');
        $this->assertNotNull($route);
        $this->assertSame('api/vendor/v1/notifications/topics', $route->uri());
        $this->assertContains('GET', $route->methods());
        $this->assertContains('auth:vendor-api', $route->gatherMiddleware());
    }

    public function test_debug_notification_endpoint_is_absent_from_each_guard(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression(
                '#^api/(?:admin|tenant|user|vendor)/v1/notifications/test/?$#',
                $route->uri(),
            );
        }
    }
}
