<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Models\Notification;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Contracts\BillingNoticeSettingsServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingNoticeChannel;
use Modules\Subscription\App\Enums\BillingNoticeDeliveryStatus as DeliveryStatus;
use Modules\Subscription\App\Enums\BillingNoticeMode;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Jobs\DeliverBillingNoticeJob;
use Modules\Subscription\App\Models\SubscriptionNotice;
use Modules\Subscription\App\Models\SubscriptionNoticeDelivery;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class BillingNoticeIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_refused_inbox_delivery_receipt_rolls_back_the_notice_before_retry(): void
    {
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $this->billingStaff($tenant, true);
        $service = app(BillingNoticeServiceInterface::class);
        $service->enqueue($tenant->id, 'invoice:paid:5', 'test_payment_paid', ['invoice_id' => 5]);
        $notice = SubscriptionNotice::sole();
        $veto = true;
        SubscriptionNoticeDelivery::updating(static function (SubscriptionNoticeDelivery $delivery) use (&$veto): bool {
            return ! $veto || $delivery->status !== DeliveryStatus::SENT;
        });
        $service->deliver($tenant->id, $notice->id);
        self::assertSame(0, Notification::count());
        self::assertSame(DeliveryStatus::FAILED, $notice->deliveries()->sole()->status);
        $veto = false;
        $service->retry($tenant->id, $notice->id);
        $service->deliver($tenant->id, $notice->id);
        $service->deliver($tenant->id, $notice->id);
        self::assertSame(1, Notification::count());
        self::assertSame(DeliveryStatus::SENT, $notice->deliveries()->sole()->status);
        self::assertSame(2, $notice->deliveries()->sole()->attempts);
    }

    public function test_billing_notice_is_idempotent_private_and_bilingual(): void
    {
        $first = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $owner = $this->billingStaff($first, true);
        $this->billingStaff($other, true);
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
        self::assertSame(['type' => Notification::PRIVATE_BILLING_TYPE, 'url' => '/subscription'], $notification->data);
        $broadcasts = app(NotificationServiceInterface::class);
        self::assertNull($broadcasts->getNotification((int) $notification->id));
        self::assertFalse($broadcasts->deleteNotification((int) $notification->id));
        self::assertSame(0, $broadcasts->getStatistics()['total']);
    }

    public function test_trial_reminders_repeat_safely_and_remain_pending_without_an_owner(): void
    {
        $tenant = Tenant::factory()->create();
        $billing = app(SubscriptionServiceInterface::class);
        $plan = $this->noticePlan($billing);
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
        $owner = $this->billingStaff($tenant, true);
        $service->deliver((int) $tenant->id, (int) $notices->first()->id);
        self::assertSame(1, Notification::where('user_id', $owner->id)->count());
    }

    public function test_only_the_active_owner_can_change_delivery_and_delegates_must_belong_to_the_store(): void
    {
        config(['tenancy.enabled' => true]);
        $store = Tenant::factory()->create();
        $owner = $this->billingStaff($store, true);
        $delegate = $this->billingStaff($store);
        $outsider = $this->billingStaff(Tenant::factory()->create());
        $path = '/api/tenant/v1/subscription/notifications';

        $this->actingAs($owner, 'tenant-api')->getJson($path)->assertOk()->assertJsonPath('data.mode', 1);
        $this->putJson($path, ['mode' => 2, 'delegate_ids' => [$outsider->id]])->assertNotFound();
        $this->putJson($path, ['mode' => 2, 'delegate_ids' => [$delegate->id]])
            ->assertOk()->assertJsonPath('data.mode', 2)->assertJsonPath('data.delegates.0.selected', true);
        $this->actingAs($delegate, 'tenant-api')->putJson($path, ['mode' => 1, 'delegate_ids' => []])->assertForbidden();
    }

    public function test_email_delivery_requires_the_exact_verified_address_and_a_current_delegate(): void
    {
        // Hold the job until revocation; sync delivery would legitimately
        // send before the delegate changes.
        Queue::fake([DeliverBillingNoticeJob::class]);
        config(['subscription.mail_enabled' => true, 'mail.default' => 'array']);
        $store = Tenant::factory()->create();
        $owner = $this->billingStaff($store, true);
        $delegate = $this->billingStaff($store);
        $tenantId = (int) $store->id;
        $settings = app(BillingNoticeSettingsServiceInterface::class);
        $settings->update($tenantId, (int) $owner->id, BillingNoticeMode::IN_APP_AND_EMAIL, [(int) $delegate->id]);
        foreach ([$owner, $delegate] as $account) {
            DB::table('subscription_notice_addresses')->insert([
                'tenant_id' => $tenantId,
                'admin_id' => $account->id,
                'address_hash' => hash_hmac('sha256', mb_strtolower($account->email), (string) config('app.key')),
                'challenge_id' => 'e84f379d-5202-45c7-9a72-9a76f5a7f84c',
                'challenge_hash' => Hash::make('123456'),
                'expires_at' => now()->addMinutes(10),
            ]);
            self::assertSame('verified', $settings->verify($tenantId, (int) $account->id, '123456')['email_status']);
        }

        $notices = app(BillingNoticeServiceInterface::class);
        $notices->enqueue($tenantId, 'paid-1', 'test_payment_paid', []);
        $first = (int) SubscriptionNotice::where('source_key', 'paid-1')->value('id');
        self::assertNull(SubscriptionNotice::findOrFail($first)->sent_at);
        Queue::assertPushed(DeliverBillingNoticeJob::class, 1);
        $settings->update($tenantId, (int) $owner->id, BillingNoticeMode::IN_APP_AND_EMAIL, []);
        $notices->deliver($tenantId, $first);
        $notices->deliver($tenantId, $first);
        self::assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
        self::assertSame(1, Notification::where('tenant_id', $tenantId)->count());

        $owner->update(['email' => 'updated-owner@example.test']);
        self::assertSame('unverified', $settings->settings($tenantId, (int) $owner->id)['email_status']);
        $notices->enqueue($tenantId, 'paid-2', 'test_payment_paid', []);
        $notices->deliver($tenantId, (int) SubscriptionNotice::where('source_key', 'paid-2')->value('id'));
        self::assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
        self::assertSame(2, Notification::where('tenant_id', $tenantId)->count());
    }

    public function test_automatic_recovery_keeps_aged_pending_delivery_identity_and_leaves_email_uncertain(): void
    {
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $owner = $this->billingStaff($tenant, true);
        $service = app(BillingNoticeServiceInterface::class);
        $service->enqueue($tenantId, 'outage', 'test_payment_paid', []);
        $notice = SubscriptionNotice::where('source_key', 'outage')->firstOrFail();
        $inbox = $notice->deliveries()->sole();
        $mail = $notice->deliveries()->create([
            'tenant_id' => $tenantId,
            'admin_id' => $owner->id,
            'channel' => BillingNoticeChannel::EMAIL,
            'status' => DeliveryStatus::SENDING,
            'attempts' => 1,
        ]);
        $service->enqueue($tenantId, 'interrupted-after-inbox', 'test_payment_paid', []);
        $interrupted = SubscriptionNotice::where('source_key', 'interrupted-after-inbox')->firstOrFail();
        $interrupted->deliveries()->sole()->update(['status' => DeliveryStatus::SKIPPED]);
        $interruptedMail = $interrupted->deliveries()->create([
            'tenant_id' => $tenantId,
            'admin_id' => $owner->id,
            'channel' => BillingNoticeChannel::EMAIL,
            'status' => DeliveryStatus::SENDING,
            'attempts' => 1,
        ]);
        $queued = Queue::pushed(DeliverBillingNoticeJob::class)->count();
        $this->travel(2)->days();

        self::assertSame(1, $service->retryPending());
        self::assertSame(0, $service->retryPending());
        Queue::assertPushed(DeliverBillingNoticeJob::class, $queued + 1);
        self::assertSame(DeliveryStatus::UNCERTAIN, $mail->refresh()->status);
        self::assertSame(DeliveryStatus::UNCERTAIN, $interruptedMail->refresh()->status);
        self::assertNotNull($interrupted->refresh()->sent_at);

        $service->deliver($tenantId, (int) $notice->id);
        $service->deliver($tenantId, (int) $notice->id);
        self::assertSame(DeliveryStatus::SENT, $inbox->refresh()->status);
        self::assertSame(DeliveryStatus::UNCERTAIN, $mail->refresh()->status);
        self::assertSame(1, $mail->attempts);
        self::assertSame(2, $notice->deliveries()->count());
        self::assertSame(1, Notification::where('tenant_id', $tenantId)->count());
    }

    public function test_only_authorized_finance_can_requeue_a_stranded_pending_delivery(): void
    {
        config(['tenancy.enabled' => true]);
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $this->billingStaff($tenant, true);
        $service = app(BillingNoticeServiceInterface::class);
        $service->enqueue((int) $tenant->id, 'manual-outage', 'test_payment_paid', []);
        $notice = SubscriptionNotice::where('source_key', 'manual-outage')->firstOrFail();
        $delivery = $notice->deliveries()->sole();
        $this->travel(2)->days();

        $path = '/api/admin/v1/tenants/'.$tenant->id.'/subscription/notices';
        $retry = $path.'/'.$notice->id.'/retry';
        $this->postJson($retry)->assertUnauthorized();
        $readerRole = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => ['subscriptions.show']]);
        $reader = Admin::factory()->create(['role_id' => $readerRole->id]);
        $this->actingAs($reader, 'admin-api')->getJson($path)->assertOk()->assertJsonPath('data.data.0.can_retry', true);
        $this->postJson($retry)->assertForbidden();

        $financeRole = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $finance = Admin::factory()->create(['role_id' => $financeRole->id]);
        $this->actingAs($finance, 'admin-api')
            ->postJson('/api/admin/v1/tenants/'.$other->id.'/subscription/notices/'.$notice->id.'/retry')->assertNotFound();
        $this->postJson($retry)->assertAccepted()
            ->assertJsonPath('data.deliveries.0.id', $delivery->id)->assertJsonPath('data.deliveries.0.status', 'pending');
        $this->postJson($retry)->assertUnprocessable();
    }

    public function test_delayed_quota_and_reminder_alerts_are_skipped_when_their_conditions_change(): void
    {
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $this->billingStaff($tenant, true);
        $staff = $this->billingStaff($tenant);
        $billing = app(SubscriptionServiceInterface::class);
        $plan = $this->noticePlan($billing, ['max_staff' => 2]);
        $subscription = $billing->enroll($tenantId, (int) $plan->id);
        $service = app(BillingNoticeServiceInterface::class);
        $service->queueQuotaWarnings($tenantId, 'staff');
        $service->processReminders();
        $billing->cancel($tenantId, true);
        $notices = SubscriptionNotice::whereIn('action', ['quota_80', 'quota_100', 'trial_ending_7', 'cancellation_scheduled'])->get();
        self::assertCount(4, $notices);

        $staff->update(['is_active' => 0]);
        $subscription->update(['trial_ends_at' => now()->addDays(6)]);
        $billing->cancel($tenantId, false);

        foreach ($notices as $notice) {
            $service->deliver($tenantId, (int) $notice->id);
            self::assertSame(DeliveryStatus::SKIPPED, $notice->deliveries()->sole()->status);
        }
        self::assertSame(0, Notification::where('tenant_id', $tenantId)->count());
    }

    public function test_delayed_downgrade_blocker_is_skipped_after_usage_fits_the_target_package(): void
    {
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        $this->billingStaff($tenant, true);
        $staff = $this->billingStaff($tenant);
        $billing = app(SubscriptionServiceInterface::class);
        $plan = $this->noticePlan($billing);
        $target = $this->noticePlan($billing, ['slug' => 'smaller-notice-plan', 'max_staff' => 1]);
        $subscription = $billing->enroll($tenantId, (int) $plan->id);
        $subscription->update([
            'status' => SubscriptionStatus::PAST_DUE,
            'pending_plan_id' => $target->id,
            'trial_ends_at' => null,
            'period_starts_at' => now()->subMonthNoOverflow(),
            'period_ends_at' => now()->subDay(),
            'paid_grace_ends_at' => now()->addDay(),
            'exception_code' => 'scheduled_change_blocked',
        ]);
        $service = app(BillingNoticeServiceInterface::class);
        $service->enqueue($tenantId, 'existing-blocker', 'scheduled_change_blocked', ['plan_id' => $target->id]);
        $existing = SubscriptionNotice::where('source_key', 'existing-blocker')->firstOrFail();
        $service->deliver($tenantId, (int) $existing->id);
        self::assertSame(DeliveryStatus::SENT, $existing->deliveries()->sole()->status);

        $service->enqueue($tenantId, 'downgrade-blocked', 'scheduled_change_blocked', ['plan_id' => $target->id]);
        $notice = SubscriptionNotice::where('source_key', 'downgrade-blocked')->firstOrFail();
        $staff->update(['is_active' => 0]);
        $service->deliver($tenantId, (int) $notice->id);

        self::assertSame(DeliveryStatus::SKIPPED, $notice->deliveries()->sole()->status);
        self::assertSame(1, Notification::where('tenant_id', $tenantId)->count());
    }

    private function noticePlan(SubscriptionServiceInterface $billing, array $overrides = []): SubscriptionPlan
    {
        return $billing->createPlan(array_replace([
            'slug' => 'reminder-test', 'version' => 1, 'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '10.00',
            'trial_days' => 7, 'grace_days' => 3, 'max_vendors' => 0, 'marketplace_enabled' => 0, 'is_test' => 1,
            'is_active' => 1, 'is_published' => 1, 'en' => ['name' => 'Reminder test'], 'ar' => ['name' => 'تجربة التذكير'],
        ], $overrides));
    }

    private function billingStaff(Tenant $tenant, bool $owner = false): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'is_owner' => (int) $owner]);
    }
}
