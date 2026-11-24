<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Notification\App\Enums\NotificationTarget;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Repositories\NotificationRepository;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Vendor guard (`vendor-api`) notification surface.
 *
 * The vendor admin inbox mirrors the tenant/user inboxes: recipient-scoped by
 * (user_id, user_type), auth-only authorization, and the same topic
 * subscription endpoints. VendorAdmin is now also a first-class notification
 * recipient type so Platform Admins can address vendor admins directly.
 */
class VendorNotificationSurfaceTest extends TestCase
{
    use RefreshDatabase;

    private function repository(): NotificationRepository
    {
        return $this->app->make(NotificationRepository::class);
    }

    #[DataProvider('vendorRoutes')]
    public function test_vendor_routes_are_registered(string $name, string $uri): void
    {
        $route = Route::getRoutes()->getByName($name);

        $this->assertNotNull($route, "Route {$name} should be registered.");
        $this->assertSame(ltrim($uri, '/'), $route->uri());
        $this->assertContains('auth:vendor-api', $route->gatherMiddleware());
    }

    public static function vendorRoutes(): array
    {
        return [
            'index' => ['vendor-api.notifications.index', '/api/vendor/v1/notifications'],
            'show' => ['vendor-api.notifications.show', '/api/vendor/v1/notifications/{id}'],
            'mark as read' => ['vendor-api.notifications.mark-as-read', '/api/vendor/v1/notifications/{id}/mark-as-read'],
            'mark all as read' => ['vendor-api.notifications.mark-all-as-read', '/api/vendor/v1/notifications/mark-all-as-read'],
            'unread count' => ['vendor-api.notifications.unread-count', '/api/vendor/v1/notifications/unread-count'],
            'dismiss' => ['vendor-api.notifications.dismiss', '/api/vendor/v1/notifications/{id}/dismiss'],
            'topics' => ['vendor-api.notifications.topics', '/api/vendor/v1/notifications/topics'],
            'subscriptions' => ['vendor-api.notifications.subscriptions', '/api/vendor/v1/notifications/subscriptions'],
            'subscribe' => ['vendor-api.notifications.topics.subscribe', '/api/vendor/v1/notifications/topics/subscribe'],
            'unsubscribe' => ['vendor-api.notifications.topics.unsubscribe', '/api/vendor/v1/notifications/topics/unsubscribe'],
        ];
    }

    public function test_vendor_topics_is_not_swallowed_by_the_id_wildcard(): void
    {
        $route = Route::getRoutes()->match(
            Request::create('/api/vendor/v1/notifications/topics', 'GET')
        );

        $this->assertSame('topics', $route->getActionMethod());
    }

    public function test_vendor_inbox_requires_authentication(): void
    {
        $this->getJson('/api/vendor/v1/notifications')->assertUnauthorized();
    }

    public function test_vendor_admin_is_a_recognised_recipient_type(): void
    {
        $this->assertSame(VendorAdmin::class, NotificationUserType::getClass(NotificationUserType::VENDOR_ADMIN->value));
        $this->assertSame(NotificationUserType::VENDOR_ADMIN, NotificationUserType::fromClass(VendorAdmin::class));
        $this->assertSame('Vendor Admin', NotificationUserType::label(NotificationUserType::VENDOR_ADMIN->value));
        $this->assertContains(NotificationUserType::VENDOR_ADMIN->value, NotificationUserType::getValues());
    }

    /**
     * label() previously matched an int against enum cases with no default
     * arm, so every call threw UnhandledMatchError.
     */
    public function test_user_type_label_never_throws_for_unknown_values(): void
    {
        $this->assertSame('Unknown', NotificationUserType::label(999));
        $this->assertFalse(NotificationUserType::isValidValue(999));
    }

    public function test_vendor_admin_targets_exist(): void
    {
        $this->assertSame('All Vendor Admins', NotificationTarget::ALL_VENDOR_ADMINS->label());
        $this->assertSame('Specific Vendor Admins', NotificationTarget::SPECIFIC_VENDOR_ADMINS->label());
    }

    public function test_vendor_admin_inbox_is_scoped_to_the_recipient(): void
    {
        $notification = $this->repository()->create([
            'user_id' => null,
            'user_type' => VendorAdmin::class,
            'channel' => 'database',
            'type' => 'custom',
            'status' => 'pending',
            'title' => 'Vendor broadcast',
            'message' => 'Body',
            'is_broadcast' => true,
        ]);

        NotificationUser::create([
            'system_notification_id' => $notification->id,
            'user_id' => 21,
            'user_type' => VendorAdmin::class,
            'channel' => 'database',
            'status' => 'sent',
        ]);

        $mine = $this->repository()->getUserNotifications(21, VendorAdmin::class);
        $this->assertSame(1, $mine->total());

        // A different vendor admin sees nothing.
        $theirs = $this->repository()->getUserNotifications(22, VendorAdmin::class);
        $this->assertSame(0, $theirs->total());
    }
}
