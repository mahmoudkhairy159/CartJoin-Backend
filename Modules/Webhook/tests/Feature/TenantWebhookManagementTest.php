<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Illuminate\Support\Str;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookResource;
use Modules\Webhook\App\Models\TenantWebhook;
use Tests\TestCase;

final class TenantWebhookManagementTest extends TestCase
{
    public function test_resource_never_serializes_secret(): void
    {
        $webhook = new TenantWebhook(['tenant_id' => 1, 'url' => 'https://example.com/hook', 'secret' => Str::random(64), 'events' => ['order.placed'], 'is_active' => 1]);
        $array = (new TenantWebhookResource($webhook))->toArray(request());

        $this->assertArrayNotHasKey('secret', $array);
        $this->assertArrayNotHasKey('tenant_id', $array);
    }
}
