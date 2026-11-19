<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationTopic;
use Modules\Notification\App\Repositories\NotificationRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regression cover for two defects the 024 audit left behind.
 *
 *  1. The audit reshaped the repository's finder to take a Prettus-style
 *     $columns argument but did not update the Admin controller call sites,
 *     which kept passing the relation list positionally. Relations silently
 *     stopped eager-loading, so `user`/`topic`/`users` vanished from the
 *     admin show payload (JsonResource::whenLoaded returns nothing).
 *
 *  2. On the tenant and user surfaces, GET /notifications/{id} was registered
 *     before GET /notifications/topics, so the wildcard swallowed the static
 *     segment and /topics dispatched to show('topics').
 */
class NotificationRoutingAndEagerLoadingTest extends TestCase
{
    use RefreshDatabase;

    private const USER_CLASS = 'Modules\\User\\App\\Models\\User';

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);

        $this->admin = Admin::create([
            'name' => 'Routing Admin',
            'username' => 'routing_admin',
            'email' => 'routing@example.test',
            'phone' => '1000000003',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    public function test_admin_show_eager_loads_the_requested_relations(): void
    {
        $topic = NotificationTopic::create([
            'key' => 'system.announcement',
            'name' => 'Announcement',
            'type' => 'system',
            'is_system' => true,
            'is_active' => true,
        ]);

        $notification = $this->app->make(NotificationRepository::class)->create([
            'topic_id' => $topic->id,
            'user_id' => 1,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'type' => 'custom',
            'status' => 'pending',
            'title' => 'Hello',
            'message' => 'Body',
            'translations' => ['en' => ['title' => 'Hello', 'message' => 'Body']],
        ]);

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/notifications/{$notification->id}");

        $response->assertOk();
        // `topic` is emitted through whenLoaded(), so its presence proves the
        // relation actually got eager-loaded rather than silently dropped.
        $response->assertJsonPath('data.topic.id', $topic->id);
        $response->assertJsonPath('data.topic.key', 'system.announcement');
        $response->assertJsonPath('data.title', 'Hello');
    }

    public function test_admin_show_returns_404_for_a_missing_notification(): void
    {
        $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/notifications/999999')
            ->assertNotFound();
    }

    public function test_generic_notification_edits_cannot_create_a_private_draft_inbox_link(): void
    {
        $notification = $this->app->make(NotificationRepository::class)->create([
            'channel' => 'database', 'type' => 'custom', 'status' => 'sent',
            'translations' => ['en' => ['title' => 'Update', 'message' => 'A generic notice.']],
        ]);

        $this->actingAs($this->admin, 'admin-api')->putJson('/api/admin/v1/notifications/'.$notification->id, [
            'type' => Notification::PRIVATE_ORDER_DRAFT_TYPE,
            'data' => ['url' => 'https://unapproved.example.test/order-drafts'],
        ])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->assertDatabaseHas('system_notifications', ['id' => $notification->id, 'type' => 'custom']);
    }

    #[DataProvider('staticSegmentRoutes')]
    public function test_static_segments_are_not_swallowed_by_the_id_wildcard(string $uri, string $expectedAction): void
    {
        $route = Route::getRoutes()->match(
            Request::create($uri, 'GET')
        );

        $this->assertSame(
            $expectedAction,
            $route->getActionMethod(),
            "{$uri} must dispatch to {$expectedAction}(), not be captured by /{id}."
        );
    }

    public static function staticSegmentRoutes(): array
    {
        return [
            'user topics' => ['/api/user/v1/notifications/topics', 'topics'],
            'user subscriptions' => ['/api/user/v1/notifications/subscriptions', 'subscriptions'],
            'tenant topics' => ['/api/tenant/v1/notifications/topics', 'topics'],
            'tenant subscriptions' => ['/api/tenant/v1/notifications/subscriptions', 'subscriptions'],
            'admin statistics' => ['/api/admin/v1/notifications/statistics/overview', 'statistics'],
        ];
    }

    public function test_the_admin_test_endpoint_is_gone(): void
    {
        $this->assertNull(
            Route::getRoutes()->getByName('admin-api.notifications.test'),
            'The debug-only POST /notifications/test endpoint should no longer be registered.'
        );
    }
}
