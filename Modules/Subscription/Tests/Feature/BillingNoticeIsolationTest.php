<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Notification\App\Models\Notification;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Models\SubscriptionNotice;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Tests\TestCase;

final class BillingNoticeIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_notice_is_idempotent_private_and_bilingual(): void
    {
        $first = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $owner = TenantAdmin::factory()->owner()->create(['tenant_id' => $first->id]);
        TenantAdmin::factory()->owner()->create(['tenant_id' => $other->id]);
        TenantAdmin::factory()->create(['tenant_id' => $first->id, 'is_owner' => 0]);
        $service = app(BillingNoticeServiceInterface::class);
        $service->enqueue((int) $first->id, 'invoice:paid:1', 'test_payment_paid', ['invoice_id' => 1]);
        $service->enqueue((int) $first->id, 'invoice:paid:1', 'test_payment_paid', ['invoice_id' => 1]);
        self::assertSame(1, SubscriptionNotice::count());
        $notice = SubscriptionNotice::firstOrFail();
        $service->deliver((int) $first->id, (int) $notice->id);
        $service->deliver((int) $first->id, (int) $notice->id);
        self::assertSame(1, Notification::count());
        $notification = Notification::firstOrFail();
        self::assertSame((int) $first->id, (int) $notification->tenant_id);
        self::assertSame((int) $owner->id, (int) $notification->user_id);
        self::assertSame(TenantAdmin::class, $notification->user_type);
        self::assertNotNull($notice->fresh()->sent_at);
        self::assertSame(2, $notification->translations()->count());
    }

    public function test_trial_reminders_repeat_safely_and_remain_pending_without_an_owner(): void
    {
        $tenant = Tenant::factory()->create();
        $billing = app(SubscriptionServiceInterface::class);
        $plan = $billing->createPlan(['slug' => 'reminder-test', 'version' => 1, 'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '10.00', 'trial_days' => 7, 'grace_days' => 3, 'max_vendors' => 0, 'marketplace_enabled' => 0, 'is_test' => 1, 'is_active' => 1, 'is_published' => 1, 'en' => ['name' => 'Reminder test'], 'ar' => ['name' => 'تجربة التذكير']]);
        $billing->enroll((int) $tenant->id, (int) $plan->id);
        $service = app(BillingNoticeServiceInterface::class);
        $service->processReminders();
        $service->processReminders();
        $notices = SubscriptionNotice::where('action', 'trial_ending_7')->get();
        self::assertCount(1, $notices);
        try {
            $service->deliver((int) $tenant->id, (int) $notices->first()->id);
            self::fail('Missing owner should remain an explicit delivery failure.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('No active owner', $e->getMessage());
        }
        self::assertNull($notices->first()->fresh()->sent_at);
        $owner = TenantAdmin::factory()->owner()->create(['tenant_id' => $tenant->id]);
        $service->deliver((int) $tenant->id, (int) $notices->first()->id);
        self::assertSame(1, Notification::where('user_id', $owner->id)->count());
    }
}
