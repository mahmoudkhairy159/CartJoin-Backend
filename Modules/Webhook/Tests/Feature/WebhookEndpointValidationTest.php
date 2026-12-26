<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Services\SubscriberUrlValidator;
use Modules\Webhook\Tests\Feature\Concerns\BuildsWebhookFixtures;
use Modules\Webhook\Tests\Unit\FakeDnsValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class WebhookEndpointValidationTest extends TestCase
{
    use BuildsWebhookFixtures, RefreshDatabase;

    private const URL = '/api/tenant/v1/webhooks';

    public static function writes(): array
    {
        return ['create' => ['POST', 'en'], 'update' => ['PUT', 'ar']];
    }

    #[DataProvider('writes')]
    public function test_unexpected_resolver_failures_never_reach_the_validation_envelope(string $method, string $locale): void
    {
        $webhook = $this->existingEndpoint();
        $this->app->instance(SubscriberUrlValidator::class, new class extends SubscriberUrlValidator
        {
            protected function resolveHost(string $host): array
            {
                throw new RuntimeException('private resolver diagnostics');
            }
        });

        $this->json($method, $method === 'POST' ? self::URL : self::URL.'/'.$webhook->id, [
            'url' => 'https://new-receiver.example.test/hook',
            'events' => ['order.placed'],
        ], ['Accept-Language' => $locale])->assertUnprocessable()->assertExactJson([
            'statusCode' => 422,
            'message' => __('webhook::app.validation-failed', [], $locale),
            'errors' => ['url' => [__('webhook::app.errors.unresolved-host', [], $locale)]],
        ]);

        $this->assertDatabaseCount('tenant_webhooks', 1);
        $this->assertSame($webhook->url, $webhook->fresh()->url);
    }

    public function test_known_url_rejections_keep_their_reason_and_partial_updates_skip_resolution(): void
    {
        $webhook = $this->existingEndpoint();
        $this->app->instance(SubscriberUrlValidator::class, new FakeDnsValidator(['127.0.0.1']));
        $this->postJson(self::URL, [])->assertUnprocessable()->assertJsonValidationErrors(['url', 'events']);
        $this->postJson(self::URL, ['url' => 'https://receiver.example.test', 'events' => ['order.placed']])
            ->assertUnprocessable()->assertJsonPath('errors.url.0', __('webhook::app.errors.private-address'));
        $this->putJson(self::URL.'/'.$webhook->id, ['name' => 'Updated endpoint'])
            ->assertOk()->assertJsonPath('data.name', 'Updated endpoint');
        $this->assertSame($webhook->url, $webhook->fresh()->url);
    }

    private function existingEndpoint(): TenantWebhook
    {
        $tenant = $this->webhookTenant();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]), 'tenant-api');

        return $this->webhookFor($tenant);
    }
}
