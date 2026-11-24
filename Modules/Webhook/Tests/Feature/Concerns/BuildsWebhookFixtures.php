<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature\Concerns;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Models\TenantWebhookDeliveryAttempt;

trait BuildsWebhookFixtures
{
    /** @var list<int> */
    protected array $createdTenantIds = [];

    protected function webhookTenant(): Tenant
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $this->createdTenantIds[] = (int) $tenant->getKey();

        return $tenant;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function webhookFor(Tenant $tenant, array $overrides = []): TenantWebhook
    {
        return TenantWebhook::query()->create(array_merge([
            'tenant_id' => (int) $tenant->getKey(),
            'url' => 'https://webhook.example.test/hook',
            'secret' => bin2hex(random_bytes(32)),
            'events' => ['order.placed'],
            'is_active' => 1,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function deliveryFor(TenantWebhook $webhook, array $overrides = []): TenantWebhookDelivery
    {
        $payload = ['order_id' => 42, 'total' => '199.90'];
        $body = json_encode([
            'id' => ($overrides['public_id'] ?? (string) Str::uuid()),
            'event' => ($overrides['event_type'] ?? 'order.placed'),
            'schema_version' => 1,
            'occurred_at' => '2026-11-19T00:00:00+00:00',
            'data' => $payload,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return TenantWebhookDelivery::query()->create(array_merge([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => (int) $webhook->tenant_id,
            'tenant_webhook_id' => (int) $webhook->id,
            'destination_generation' => $webhook->destination_generation,
            'event_key' => hash('sha256', 'order:1'),
            'event_type' => 'order.placed',
            'schema_version' => 1,
            'occurred_at' => now(),
            'payload' => $payload,
            'payload_body' => $body,
            'signature_timestamp' => 1786010400,
            'status' => TenantWebhookDeliveryStatus::PENDING,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function attemptFor(TenantWebhookDelivery $delivery, int $number, array $overrides = []): TenantWebhookDeliveryAttempt
    {
        return $delivery->attempts()->create(array_merge([
            'tenant_id' => (int) $delivery->tenant_id,
            'attempt_number' => $number,
            'trigger' => WebhookAttemptTrigger::AUTOMATIC,
            'started_at' => now(),
        ], $overrides));
    }

    protected function cleanWebhookTables(): void
    {
        DB::table('tenant_webhook_delivery_attempts')->whereIn('tenant_id', $this->createdTenantIds)->delete();
        DB::table('tenant_webhook_replay_requests')->whereIn('tenant_id', $this->createdTenantIds)->delete();
        DB::table('tenant_webhook_events')->whereIn('tenant_id', $this->createdTenantIds)->delete();
        DB::table('tenant_webhook_deliveries')->whereIn('tenant_id', $this->createdTenantIds)->delete();
        DB::table('tenant_webhooks')->whereIn('tenant_id', $this->createdTenantIds)->delete();
        if ($this->createdTenantIds !== []) {
            DB::table('tenants')->whereIn('id', $this->createdTenantIds)->delete();
        }
        $this->createdTenantIds = [];
        app(TenantContextInterface::class)->end();
    }
}
