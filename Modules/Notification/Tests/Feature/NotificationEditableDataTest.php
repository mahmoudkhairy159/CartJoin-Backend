<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Notification\App\Contracts\NotificationCampaignServiceInterface;
use Modules\Notification\App\Enums\NotificationCampaignStatus;
use Modules\Notification\App\Enums\NotificationDeliveryStatus;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Jobs\SendNotificationJob;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Services\NotificationDeliveryService;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

class NotificationEditableDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_payload_is_only_exposed_on_an_explicit_edit_read_with_update_permission(): void
    {
        $notification = $this->notification('first');
        $this->notification('second');
        $indexUrl = '/api/admin/v1/notifications';
        $detailUrl = $indexUrl.'/'.$notification->id;

        $this->actingAs($this->admin('reader', ['notifications.show']), 'admin-api');
        $this->getJson($detailUrl.'?include_data=1')
            ->assertOk()
            ->assertJsonMissingPath('data.data');
        $this->getJson($indexUrl.'?include_data=1')
            ->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonMissingPath('data.data.0.data')
            ->assertJsonMissingPath('data.data.1.data');

        $this->actingAs($this->admin('editor', ['notifications.show', 'notifications.update']), 'admin-api');
        $this->getJson($detailUrl)->assertOk()->assertJsonMissingPath('data.data');
        $this->getJson($detailUrl.'?include_data=1')
            ->assertOk()
            ->assertJsonPath('data.data.reference', '0012')
            ->assertJsonPath('data.data.active', false);
    }

    public function test_edit_and_retry_validate_only_after_permission_and_visibility(): void
    {
        Bus::fake([SendNotificationJob::class]);
        $url = '/api/admin/v1/notifications/';
        $id = $this->notification('visible')->id;
        $private = $this->notification('private');
        $private->update(['type' => Notification::PRIVATE_BILLING_TYPE]);

        $this->getJson($url.$id.'?include_data[]=1')->assertUnauthorized();
        $this->actingAs($this->admin('reader', ['notifications.show']), 'admin-api');
        $this->postJson($url.$id.'/resend', ['locale' => []])->assertForbidden();
        $this->actingAs($this->admin('editor', ['notifications.show', 'notifications.update', 'notifications.resend']), 'admin-api');
        foreach ([$private->id, 9999] as $hidden) {
            $this->getJson($url.$hidden.'?include_data[]=1')->assertNotFound();
            $this->postJson($url.$hidden.'/resend', ['locale' => []])->assertNotFound();
        }
        $this->getJson($url.$id.'?include_data[]=1')->assertUnprocessable()->assertJsonValidationErrors('include_data');
        $this->getJson($url.$id.'?include_data=maybe')->assertUnprocessable()->assertJsonValidationErrors('include_data');
        $this->getJson($url.$id.'?include_data=false')->assertOk()->assertJsonMissingPath('data.data');
        $this->getJson($url.$id.'?include_data=yes')->assertOk()->assertJsonPath('data.data.reference', '0012');
        foreach ([[], 'invalid'] as $locale) {
            $this->postJson($url.$id.'/resend', ['locale' => $locale])->assertUnprocessable()->assertJsonValidationErrors('locale');
        }
        $this->postJson($url.$id.'/resend', ['locale' => 'ar'])->assertUnprocessable()->assertJsonPath('message', __('notification::campaign.no_retry'));
        Bus::assertNotDispatched(SendNotificationJob::class);
    }

    public function test_campaign_list_validates_pagination_for_the_current_operator(): void
    {
        $url = '/api/admin/v1/notification-campaigns';
        $this->getJson($url.'?page=0')->assertUnauthorized();
        $this->actingAs($this->admin('reader', ['notification-campaigns.show']), 'admin-api');
        $this->getJson($url.'?page=0&per_page[]=2')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($url.'?perPage=101')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
    }

    public function test_campaign_send_requires_explicit_audience_and_rejects_delivery_directives(): void
    {
        $admin = $this->admin('editor', ['notifications.send']);
        $this->actingAs($admin, 'admin-api');
        $url = '/api/admin/v1/notifications/send-notification';
        $input = [
            'user_type' => NotificationUserType::ADMIN->value,
            'title' => 'Operational notice',
            'message' => 'Database-only notification',
            'channels' => ['database'],
            'purpose' => 'operational',
        ];

        $this->postJson($url, $input)->assertUnprocessable();
        $this->postJson($url, $input + ['audience_mode' => 'selected', 'user_ids' => []])->assertUnprocessable();
        $this->postJson($url, $input + [
            'audience_mode' => 'selected', 'user_ids' => [$admin->id], 'data' => ['to' => 'other@example.test'],
        ], ['Idempotency-Key' => 'ops-notice-001'])->assertUnprocessable();

        $selected = $input + ['audience_mode' => 'selected', 'user_ids' => [$admin->id]];
        $headers = ['Idempotency-Key' => 'ops-notice-001'];
        $campaignId = $this->postJson($url, $selected, $headers)->assertAccepted()->json('data.id');
        $this->postJson($url, $selected, $headers)->assertAccepted()->assertJsonPath('data.id', $campaignId);
        $this->postJson($url, array_replace($selected, ['title' => 'Different copy']), $headers)->assertConflict();
        $this->assertDatabaseCount('notification_campaigns', 1);
    }

    public function test_campaign_reaches_only_the_selected_inbox_and_can_be_cancelled_before_dispatch(): void
    {
        $this->assertArrayNotHasKey('database', config('notification.drivers'));
        config([
            'notification.live_email_enabled' => false,
            'notification.live_push_enabled' => false,
            'queue.default' => 'database',
        ]);
        $sender = $this->admin('editor', ['notification-campaigns.manage', 'notification-campaigns.send',
            'notification-campaigns.show', 'notification-campaigns.cancel']);
        $recipient = $this->admin('reader', []);
        $this->actingAs($sender, 'admin-api');
        $path = '/api/admin/v1/notification-campaigns';
        $payload = [
            'user_type' => NotificationUserType::ADMIN->value,
            'audience_mode' => 'selected',
            'user_ids' => [$recipient->id],
            'purpose' => 'operational',
            'channels' => ['database'],
            'translations' => [
                'en' => ['title' => 'Maintenance', 'message' => 'Planned maintenance.'],
                'ar' => ['title' => 'صيانة', 'message' => 'صيانة مجدولة.'],
            ],
        ];

        $this->postJson($path.'/preview', $payload)->assertOk()->assertJsonPath('data.estimated_recipients', 1);
        $campaign = $this->postJson($path, $payload)->assertCreated()->json('data.id');
        $scheduledAt = now()->addMinute()->toIso8601String();
        $this->postJson("$path/$campaign/schedule", ['scheduled_at' => $scheduledAt])->assertOk();
        $cancelled = $this->postJson($path, $payload)->assertCreated()->json('data.id');
        $this->postJson("$path/$cancelled/schedule", ['scheduled_at' => $scheduledAt])->assertOk();
        $this->postJson("$path/$cancelled/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');

        $inbox = '/api/admin/v1/me/notifications';
        $this->getJson($inbox.'/unread-count')->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->travel(2)->minutes();
        $service = app(NotificationCampaignServiceInterface::class);
        $service->advanceCampaign($campaign);
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'default', '--once' => true])
            ->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $service->advanceCampaign($campaign);
        $service->advanceCampaign($cancelled);
        $this->getJson("$path/$campaign")->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.delivery_counts.database.accepted', 1);
        $this->getJson($inbox.'/unread-count')->assertOk()->assertJsonPath('data.unread_count', 0);

        $this->actingAs($recipient, 'admin-api');
        $item = $this->getJson($inbox, ['Accept-Language' => 'ar'])->assertOk()
            ->assertJsonPath('data.unread_count', 1)->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', 'صيانة')->json('data.items.0.id');
        $this->postJson("$inbox/$item/mark-as-read")->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->postJson("$inbox/$item/dismiss")->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->getJson($inbox)->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_legacy_edit_payload_preserves_json_types(): void
    {
        $admin = $this->admin('editor', ['notifications.show', 'notifications.update']);
        $this->actingAs($admin, 'admin-api');
        $notice = $this->notification('Legacy');
        $url = '/api/admin/v1/notifications/'.$notice->id;
        $data = ['reference' => '0013', 'enabled' => false, 'details' => (object) [], 'note' => '', 'targets' => [3, null]];

        $this->putJson($url, ['data' => $data])->assertOk();
        $reloaded = json_decode($this->getJson($url.'?include_data=1')->assertOk()->getContent(), flags: JSON_THROW_ON_ERROR)->data->data;
        $this->assertSame('0013', $reloaded->reference);
        $this->assertSame('', $reloaded->note);
        $this->assertSame([3, null], $reloaded->targets);
        $this->assertInstanceOf(\stdClass::class, $reloaded->details);
    }

    public function test_campaign_freezes_audience_across_batches_but_rechecks_account_eligibility(): void
    {
        config(['notification.live_email_enabled' => false, 'notification.live_push_enabled' => false]);
        Bus::fake([SendNotificationJob::class]);
        $sender = $this->admin('editor', ['notification-campaigns.send', 'notifications.broadcast-all']);
        Admin::factory()->count(99)->create();
        $laterEligible = Admin::factory()->create(['is_active' => 0]);
        $deactivated = Admin::factory()->create();
        $service = app(NotificationCampaignServiceInterface::class);
        $campaign = $service->create($sender, [
            'audience_mode' => 'all',
            'user_type' => NotificationUserType::ADMIN->value,
            'purpose' => 'operational',
            'type' => 'system_announcement',
            'channels' => ['database'],
            'translations' => ['en' => ['title' => 'Notice', 'message' => 'Maintenance']],
        ], null);
        $service->schedule($sender, $campaign->id, now()->addMinute());
        $this->travel(2)->minutes();

        $service->advanceCampaign($campaign->id);
        $this->assertDatabaseCount('notification_campaign_audience', 101);
        $this->assertDatabaseCount('notification_deliveries', 100);
        $laterEligible->update(['is_active' => 1]);
        $deactivated->update(['is_active' => 0]);

        $service->advanceCampaign($campaign->id);
        $service->advanceCampaign($campaign->id);
        $this->assertDatabaseMissing('notification_deliveries', ['campaign_id' => $campaign->id, 'recipient_id' => $laterEligible->id]);
        $this->assertDatabaseCount('notification_deliveries', 101);
        $delivery = NotificationDelivery::query()->where('campaign_id', $campaign->id)
            ->where('recipient_id', $deactivated->id)->sole();
        app(NotificationDeliveryService::class)->deliver($delivery->id);
        $this->assertSame(NotificationDeliveryStatus::SUPPRESSED, $delivery->refresh()->status);
    }

    public function test_campaign_started_before_snapshots_does_not_expand_its_unrecorded_audience(): void
    {
        $sender = $this->admin('editor', ['notification-campaigns.send']);
        $recipient = $this->admin('reader', []);
        $service = app(NotificationCampaignServiceInterface::class);
        $campaign = $service->create($sender, [
            'audience_mode' => 'selected',
            'user_ids' => [$recipient->id],
            'user_type' => NotificationUserType::ADMIN->value,
            'purpose' => 'operational',
            'channels' => ['database'],
            'translations' => ['en' => ['title' => 'Notice', 'message' => 'Maintenance']],
        ], null);
        $campaign->update([
            'status' => NotificationCampaignStatus::PROCESSING,
            'started_at' => now()->subMinute(),
            'scheduled_by' => $sender->id,
            'audience_max_id' => $recipient->id,
        ]);

        $service->advanceCampaign($campaign->id);

        $this->assertDatabaseCount('notification_campaign_audience', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->assertSame(NotificationCampaignStatus::FAILED, $campaign->refresh()->status);
    }

    public function test_tenant_campaign_reports_disabled_email_and_keeps_draft_and_inbox_test_available(): void
    {
        $tenant = Tenant::factory()->create();
        DB::table('tenant_settings')->updateOrInsert(['tenant_id' => $tenant->id], ['timezone' => 'Asia/Riyadh']);
        $role = TenantRole::query()->create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $operator = TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        config([
            'notification.tenant_campaigns_enabled' => true,
            'notification.tenant_campaign_ids' => [$tenant->id],
            'notification.live_email_enabled' => false,
        ]);
        Bus::fake([SendNotificationJob::class]);
        $this->actingAs($operator, 'tenant-api');
        $path = '/api/tenant/v1/notification-campaigns';
        $this->getJson($path.'?page=-1&perPage=0')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($path.'?perPage=5')->assertOk()->assertJsonPath('data.pagination.per_page', 5);
        $input = [
            'audience_mode' => 'all',
            'user_type' => NotificationUserType::CUSTOMER->value,
            'purpose' => 'offers',
            'channels' => ['email'],
            'translations' => [
                'en' => ['title' => 'Offer', 'message' => 'An offer from the store.'],
                'ar' => ['title' => 'عرض', 'message' => 'عرض من المتجر.'],
            ],
        ];

        $this->postJson($path.'/preview', $input)->assertOk()->assertJsonPath('data.channel_availability.email', false);
        $id = $this->postJson($path, $input)->assertCreated()->assertJsonPath('data.channel_availability.email', false)->json('data.id');
        $this->getJson($path.'/'.$id)->assertOk()->assertJsonPath('data.channel_availability.email', false)
            ->assertJsonPath('data.schedule_timezone', 'Asia/Riyadh');
        $this->postJson("$path/$id/send")->assertUnprocessable();
        $this->postJson("$path/$id/schedule", ['scheduled_at' => now()->addHour()->toIso8601String()])->assertUnprocessable();
        $this->postJson($path.'/test', $input)->assertAccepted()->assertJsonPath('data.channel', 'database');
        $this->assertDatabaseCount('notification_deliveries', 1);
    }

    private function admin(string $name, array $permissions): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => $permissions,
        ]);

        return Admin::create([
            'name' => ucfirst($name),
            'username' => $name,
            'email' => $name.'@example.test',
            'phone' => $name === 'reader' ? '1000000003' : '1000000004',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    private function notification(string $title): Notification
    {
        return Notification::create([
            'user_id' => 1,
            'user_type' => User::class,
            'channel' => 'database',
            'type' => 'custom',
            'status' => 'sent',
            'title' => $title,
            'message' => 'message',
            'data' => ['reference' => '0012', 'active' => false],
        ]);
    }
}
