<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use App\Services\SmsMisrOtpSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Contracts\SmsTransportInterface;
use Modules\Notification\App\Enums\NotificationDeliveryStatus;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Services\Drivers\SmsDriver;
use Modules\Notification\App\Services\NotificationDeliveryService;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class TestSmsAdapterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['notification.test_sms_enabled' => true]);
        Http::preventStrayRequests();
    }

    public function test_simulation_stores_only_an_encrypted_short_lived_local_message(): void
    {
        $transport = app(SmsTransportInterface::class);
        self::assertTrue($transport->send('+201099880011', 'Test verification', 'Code 729143'));
        $encrypted = Cache::get('cartjoin:test-sms:'.hash('sha256', '201099880011'));
        self::assertIsString($encrypted);
        self::assertStringNotContainsString('729143', $encrypted);
        self::assertSame('Code 729143', $transport->readTestMessage('+201099880011')['message']);
        $this->travel(11)->minutes();
        self::assertNull($transport->readTestMessage('+201099880011'));
        Http::assertNothingSent();
    }

    public function test_otp_framework_bridge_never_calls_smsmisr_in_test_mode(): void
    {
        config(['smsmisr.username' => 'test-account', 'smsmisr.password' => 'not-a-live-secret']);
        self::assertTrue(app(SmsMisrOtpSender::class)->send('+201099880012', '482931'));
        self::assertStringContainsString('482931', app(SmsTransportInterface::class)->readTestMessage('+201099880012')['message']);
        Http::assertNothingSent();
    }

    public function test_unsupported_live_notification_transport_does_not_claim_success(): void
    {
        config(['notification.test_sms_enabled' => false]);
        self::assertFalse(app(SmsDriver::class)->send('+201099880011', 'Hello', 'No live adapter selected'));
        Http::assertNothingSent();
    }

    public function test_production_never_sends_or_exposes_the_test_outbox_even_if_flagged_on(): void
    {
        $this->app->instance('env', 'production');
        $transport = app(SmsTransportInterface::class);
        self::assertFalse($transport->send('+201099880011', 'Test', 'No production send'));
        Http::assertNothingSent();
        $this->expectException(\RuntimeException::class);
        $transport->readTestMessage('+201099880011');
    }

    public function test_notification_history_marks_simulation_instead_of_implying_provider_delivery(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id, 'phone' => '+201099880013']);
        app(NotificationServiceInterface::class)->sendToUser($user, 'Test notice', 'Simulated only', ['sms'], ['_notification_tenant_id' => $tenant->id]);
        $notification = Notification::firstOrFail();
        self::assertSame('test_local_outbox', $notification->data['delivery_mode']);
        self::assertSame((int) $tenant->id, (int) $notification->tenant_id);
        self::assertNotNull(app(SmsTransportInterface::class)->readTestMessage('+201099880013'));
        Http::assertNothingSent();
    }

    public function test_replayed_delivery_job_does_not_resend_an_accepted_test_message(): void
    {
        Queue::fake();
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id, 'phone' => '+201099880014']);
        $transport = $this->mock(SmsTransportInterface::class);
        $transport->shouldReceive('isTest')->andReturnTrue();
        $transport->shouldReceive('send')->once()->andReturnTrue();

        app(NotificationServiceInterface::class)->sendToUser($buyer, 'Test notice', 'Simulated only', ['sms'], ['_notification_tenant_id' => $tenant->id]);
        $delivery = NotificationDelivery::query()->firstOrFail();
        $service = app(NotificationDeliveryService::class);

        $service->deliver($delivery->id);
        $service->deliver($delivery->id);

        self::assertSame(NotificationDeliveryStatus::ACCEPTED_TEST, $delivery->fresh()->status);
        $this->assertDatabaseCount('notification_delivery_attempts', 1);
        Http::assertNothingSent();
    }
}
