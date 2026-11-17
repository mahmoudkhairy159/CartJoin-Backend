<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Repositories\NotificationRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CentralCustomerNotificationIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    public function test_global_customer_inbox_shows_only_active_store_and_platform_messages(): void
    {
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $first->id, 'phone' => null]);
        $a = $this->message($customer, $first->id);
        $b = $this->message($customer, $second->id);
        $global = $this->message($customer, null);
        $context = app(TenantContextInterface::class);
        $context->initialize($second, Surface::CUSTOMER, Origin::STOREFRONT_ADDRESS);
        $repository = app(NotificationRepository::class);
        $ids = $repository->getUserNotifications($customer->id, User::class)->getCollection()->pluck('id')->all();
        self::assertContains($b->id, $ids);
        self::assertContains($global->id, $ids);
        self::assertNotContains($a->id, $ids);
        self::assertNull($repository->findForUser($a->id, $customer->id, User::class));
        self::assertFalse($repository->markAsReadForUser($a->id, $customer->id, User::class));
        $repository->markAllAsRead($customer->id, User::class);
        self::assertNull($a->fresh()->read_at);
        self::assertNotNull($b->fresh()->read_at);
        self::assertNotNull($global->fresh()->read_at);
    }

    public function test_same_numeric_staff_id_does_not_become_customer_notification_access(): void
    {
        $store = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $store->id, 'phone' => null]);
        $staffNotice = Notification::create(['user_id' => $customer->id, 'user_type' => TenantAdmin::class, 'channel' => 'database', 'tenant_id' => $store->id, 'status' => 'sent']);
        app(TenantContextInterface::class)->initialize($store, Surface::CUSTOMER, Origin::STOREFRONT_ADDRESS);
        $repository = app(NotificationRepository::class);
        self::assertNull($repository->findForUser($staffNotice->id, $customer->id, User::class));
        self::assertFalse($repository->markAsReadForUser($staffNotice->id, $customer->id, User::class));
        $repository->markAllAsRead($customer->id, User::class);
        self::assertNull($staffNotice->fresh()->read_at);
    }

    public function test_new_store_notification_is_stamped_from_context_without_global_scoping(): void
    {
        $store = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($store, Surface::CONSOLE, Origin::UNIT_OF_WORK);
        $notification = Notification::create(['channel' => 'database', 'status' => 'sent']);
        self::assertSame((int) $store->id, (int) $notification->tenant_id);
        app(TenantContextInterface::class)->end();
        self::assertNotNull(Notification::query()->find($notification->id));
    }

    public function test_platform_admin_inbox_does_not_fall_back_to_a_customers_matching_numeric_id(): void
    {
        $store = Tenant::factory()->create();
        $customer = User::factory()->create(['tenant_id' => $store->id]);
        $message = $this->message($customer, (int) $store->id);
        $repository = app(NotificationRepository::class);
        self::assertNull($repository->findForUser($message->id, $customer->id, Admin::class));
        self::assertFalse($repository->markAsReadForUser($message->id, $customer->id, Admin::class));
        self::assertNull($message->fresh()->read_at);
    }

    private function message(User $user, ?int $tenantId): Notification
    {
        return Notification::create(['user_id' => $user->id, 'user_type' => User::class, 'tenant_id' => $tenantId, 'channel' => 'database', 'status' => 'sent']);
    }
}
