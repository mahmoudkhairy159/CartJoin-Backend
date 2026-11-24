<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationTopic;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Repositories\NotificationRepository;
use Prettus\Repository\Eloquent\BaseRepository;
use Tests\TestCase;

/**
 * REQ-024-001 / US1 — Repository Pattern Compliance (CRITICAL).
 *
 * Constitution Principle II (Module-First Architecture): every repository
 * MUST extend the project's Prettus-based CustomBaseRepository. Before this
 * audit NotificationRepository had no `extends` clause at all.
 *
 * These tests pin the compliance fix AND prove zero behavior regression for
 * the existing custom methods (polymorphic user-type targeting, pivot-table
 * queries, custom pagination, translations) now that they coexist with the
 * inherited base CRUD.
 */
class NotificationRepositoryComplianceTest extends TestCase
{
    use RefreshDatabase;

    private NotificationRepository $repository;

    private const USER_CLASS = 'Modules\\User\\App\\Models\\User';

    private const TENANT_ADMIN_CLASS = 'Modules\\TenantAdmin\\App\\Models\\TenantAdmin';

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = $this->app->make(NotificationRepository::class);
    }

    public function test_repository_extends_the_project_standard_base_class(): void
    {
        $this->assertInstanceOf(NotificationRepository::class, $this->repository);
        $this->assertInstanceOf(CustomBaseRepository::class, $this->repository);
        $this->assertInstanceOf(BaseRepository::class, $this->repository);
    }

    public function test_model_returns_the_notification_class(): void
    {
        $this->assertSame(Notification::class, $this->repository->model());
    }

    public function test_create_persists_notification_and_its_translations(): void
    {
        $notification = $this->repository->create([
            'user_id' => 1,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'type' => 'custom',
            'title' => 'Hello',
            'message' => 'World',
            'status' => 'pending',
            'translations' => [
                'en' => ['title' => 'Hello', 'message' => 'World'],
                'ar' => ['title' => 'مرحبا', 'message' => 'عالم'],
            ],
        ]);

        $this->assertInstanceOf(Notification::class, $notification);
        $this->assertDatabaseHas('system_notifications', ['id' => $notification->id]);
        $this->assertDatabaseHas('system_notification_translations', [
            'system_notification_id' => $notification->id,
            'locale' => 'en',
            'title' => 'Hello',
        ]);
        $this->assertDatabaseHas('system_notification_translations', [
            'system_notification_id' => $notification->id,
            'locale' => 'ar',
        ]);
    }

    public function test_get_one_by_id_eager_loads_translations_by_default_and_topic_when_requested(): void
    {
        $topic = NotificationTopic::create([
            'key' => 'system.announcement',
            'name' => 'Announcement',
            'type' => 'system',
            'is_system' => true,
            'is_active' => true,
        ]);

        $created = $this->repository->create([
            'topic_id' => $topic->id,
            'user_id' => 1,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'title' => 'T',
            'message' => 'M',
            'status' => 'pending',
        ]);

        // getOneById() always eager-loads translations; topic only via $with.
        $found = $this->repository->getOneById($created->id, ['topic']);

        $this->assertNotNull($found);
        $this->assertTrue($found->relationLoaded('translations'));
        $this->assertTrue($found->relationLoaded('topic'));
        $this->assertSame($topic->id, $found->topic->id);
    }

    public function test_get_one_by_id_returns_null_for_missing_id(): void
    {
        $this->assertNull($this->repository->getOneById(999999));
    }

    public function test_list_notifications_paginates_and_applies_filter(): void
    {
        $this->repository->create([
            'user_id' => 1,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'title' => 'In-app',
            'message' => 'M',
            'status' => 'pending',
        ]);
        $this->repository->create([
            'user_id' => 2,
            'user_type' => self::USER_CLASS,
            'channel' => 'fcm',
            'title' => 'Push',
            'message' => 'M',
            'status' => 'pending',
        ]);

        // Filter channel=database -> only the in-app row.
        $result = $this->repository->listNotifications(['channel' => 'database'], [], [], [], 10);

        $this->assertSame(1, $result->total());
        $this->assertSame('database', $result->items()[0]->channel);
    }

    public function test_statistics_returns_one_aggregated_payload(): void
    {
        foreach (['sent', 'sent', 'pending', 'failed'] as $index => $status) {
            $this->repository->create([
                'user_id' => 1,
                'user_type' => self::USER_CLASS,
                'channel' => 'database',
                'title' => 'S'.$index,
                'message' => 'M',
                'status' => $status,
                'read_at' => $index === 0 ? now() : null,
            ]);
        }

        $this->assertSame(
            ['total' => 4, 'sent' => 2, 'pending' => 1, 'failed' => 1, 'read' => 1, 'unread' => 3],
            $this->repository->statistics()
        );
    }

    public function test_update_uses_prettus_argument_order_and_returns_bool_like(): void
    {
        $notification = $this->repository->create([
            'user_id' => 1,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'title' => 'Old',
            'message' => 'M',
            'status' => 'pending',
        ]);

        // CustomBaseRepository order: updateOne(array $data, $id).
        $updated = $this->repository->updateOne(['status' => 'sent'], $notification->id);

        $this->assertTrue((bool) $updated);
        $this->assertSame('sent', Notification::find($notification->id)->status);
    }

    public function test_update_returns_false_for_missing_id(): void
    {
        $this->assertFalse((bool) $this->repository->updateOne(['status' => 'sent'], 999999));
    }

    public function test_sync_translations_replaces_locale_rows(): void
    {
        $notification = $this->repository->create([
            'user_id' => 1,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'title' => 'Old',
            'message' => 'Old body',
            'status' => 'pending',
            'translations' => ['en' => ['title' => 'Old', 'message' => 'Old body']],
        ]);

        $this->assertTrue($this->repository->syncTranslations($notification->id, [
            'en' => ['title' => 'New', 'message' => 'New body'],
            'ar' => ['title' => 'جديد', 'message' => 'نص'],
        ]));

        $this->assertDatabaseHas('system_notification_translations', [
            'system_notification_id' => $notification->id,
            'locale' => 'en',
            'title' => 'New',
        ]);
        $this->assertDatabaseHas('system_notification_translations', [
            'system_notification_id' => $notification->id,
            'locale' => 'ar',
        ]);
    }

    public function test_sync_translations_returns_false_for_missing_id(): void
    {
        $this->assertFalse($this->repository->syncTranslations(999999, [
            'en' => ['title' => 'X', 'message' => 'Y'],
        ]));
    }

    public function test_delete_removes_the_notification(): void
    {
        $notification = $this->repository->create([
            'user_id' => 1,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'title' => 'X',
            'message' => 'M',
            'status' => 'pending',
        ]);

        $deleted = $this->repository->deleteOne($notification->id);

        $this->assertTrue((bool) $deleted);
        $this->assertNull(Notification::find($notification->id));
    }

    public function test_delete_returns_false_for_missing_id(): void
    {
        $this->assertFalse((bool) $this->repository->deleteOne(999999));
    }

    public function test_find_for_user_resolves_a_direct_recipient_notification(): void
    {
        $notification = $this->repository->create([
            'user_id' => 42,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'title' => 'Direct',
            'message' => 'M',
            'status' => 'sent',
        ]);

        $found = $this->repository->findForUser($notification->id, 42, self::USER_CLASS);

        $this->assertNotNull($found);
        $this->assertSame($notification->id, $found->id);
    }

    public function test_find_for_user_returns_null_for_other_recipient(): void
    {
        $notification = $this->repository->create([
            'user_id' => 42,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'title' => 'Direct',
            'message' => 'M',
            'status' => 'sent',
        ]);

        $this->assertNull($this->repository->findForUser($notification->id, 99, self::USER_CLASS));
    }

    public function test_mark_as_read_for_user_updates_a_pivot_row_for_tenant_admin_recipient(): void
    {
        $notification = $this->repository->create([
            'user_id' => null,
            'user_type' => self::TENANT_ADMIN_CLASS,
            'channel' => 'database',
            'type' => 'custom',
            'title' => 'Broadcast',
            'message' => 'M',
            'status' => 'pending',
            'is_broadcast' => true,
        ]);

        NotificationUser::create([
            'system_notification_id' => $notification->id,
            'user_id' => 7,
            'user_type' => self::TENANT_ADMIN_CLASS,
            'channel' => 'database',
            'status' => 'sent',
        ]);

        $marked = $this->repository->markAsReadForUser($notification->id, 7, self::TENANT_ADMIN_CLASS);

        $this->assertTrue($marked);
        $this->assertNotNull(NotificationUser::where('system_notification_id', $notification->id)->value('read_at'));
    }

    public function test_get_user_notifications_lists_via_pivot_for_a_recipient(): void
    {
        $notification = $this->repository->create([
            'user_id' => null,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'title' => 'Broadcast',
            'message' => 'M',
            'status' => 'pending',
            'is_broadcast' => true,
        ]);

        NotificationUser::create([
            'system_notification_id' => $notification->id,
            'user_id' => 5,
            'user_type' => self::USER_CLASS,
            'channel' => 'database',
            'status' => 'sent',
        ]);

        $list = $this->repository->getUserNotifications(5, self::USER_CLASS);

        $this->assertSame(1, $list->total());
        $this->assertSame($notification->id, $list->items()[0]->id);
    }

    public function test_inbox_visibility_read_count_and_dismissal_use_the_recipient_database_delivery(): void
    {
        $broadcast = $this->repository->create([
            'channel' => 'fcm',
            'status' => 'pending',
            'is_broadcast' => true,
            'read_at' => now(),
            'translations' => ['ar' => ['title' => 'تم شحن طلبك', 'message' => 'تفاصيل الشحنة']],
            'data' => ['order_id' => 12],
        ]);
        foreach ([42, 43, 44] as $recipient) {
            NotificationUser::create([
                'system_notification_id' => $broadcast->id,
                'user_id' => $recipient,
                'user_type' => self::USER_CLASS,
                'channel' => 'database',
                'status' => $recipient === 44 ? 'pending' : 'sent',
            ]);
        }
        foreach ([
            ['user_type' => null, 'channel' => 'database', 'status' => 'sent'],
            ['user_type' => self::USER_CLASS, 'channel' => 'fcm', 'status' => 'sent'],
            ['user_type' => self::USER_CLASS, 'channel' => 'database', 'status' => 'pending'],
        ] as $hidden) {
            $notification = $this->repository->create($hidden + ['user_id' => 42]);
            $this->assertNull($this->repository->findForUser($notification->id, 42, self::USER_CLASS));
            $this->assertFalse($this->repository->markAsReadForUser($notification->id, 42, self::USER_CLASS));
            $this->assertFalse($this->repository->dismissForUser($notification->id, 42, self::USER_CLASS));
        }

        $query = ['read' => false, 'category' => 'orders', 'search' => 'الشحنة'];
        $list = $this->repository->getUserNotifications(42, self::USER_CLASS, $query);
        $this->assertSame([$broadcast->id], $list->getCollection()->pluck('id')->all());
        $this->assertSame(1, $this->repository->unreadCount(42, self::USER_CLASS));
        $this->assertSame(0, $this->repository->unreadCount(44, self::USER_CLASS));
        $this->assertFalse($this->repository->markAsRead($broadcast->id));

        $this->assertTrue($this->repository->markAsReadForUser($broadcast->id, 42, self::USER_CLASS));
        $this->assertSame(0, $this->repository->unreadCount(42, self::USER_CLASS));
        $this->assertSame(1, $this->repository->unreadCount(43, self::USER_CLASS));
        $this->assertTrue($this->repository->dismissForUser($broadcast->id, 42, self::USER_CLASS));
        $this->assertTrue($this->repository->dismissForUser($broadcast->id, 42, self::USER_CLASS));
        $this->assertNull($this->repository->findForUser($broadcast->id, 42, self::USER_CLASS));
        $this->assertNotNull($this->repository->findForUser($broadcast->id, 43, self::USER_CLASS));
        $this->assertSame('pending', $broadcast->fresh()->status);
    }
}
