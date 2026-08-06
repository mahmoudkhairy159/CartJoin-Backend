<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Modules\Webhook\App\Models\TenantWebhook;
use Tests\TestCase;

final class WebhookContainmentTest extends TestCase
{
    public function test_platform_block_overrides_tenant_activation_state(): void
    {
        $webhook = new TenantWebhook(['is_active' => 1]);
        $webhook->blocked_at = now();

        $this->assertFalse($webhook->isDeliverable());
    }
}
