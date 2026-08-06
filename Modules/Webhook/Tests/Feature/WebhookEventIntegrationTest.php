<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Modules\Webhook\App\Support\WebhookEventCatalog;
use Tests\TestCase;

final class WebhookEventIntegrationTest extends TestCase
{
    public function test_documented_v1_catalog_is_complete_and_unique(): void
    {
        $this->assertCount(16, WebhookEventCatalog::SUBSCRIBABLE);
        $this->assertSame(WebhookEventCatalog::SUBSCRIBABLE, array_values(array_unique(WebhookEventCatalog::SUBSCRIBABLE)));
        $this->assertContains('order.placed', WebhookEventCatalog::SUBSCRIBABLE);
        $this->assertContains('return.refunded', WebhookEventCatalog::SUBSCRIBABLE);
        $this->assertContains('user.registered', WebhookEventCatalog::SUBSCRIBABLE);
    }
}
