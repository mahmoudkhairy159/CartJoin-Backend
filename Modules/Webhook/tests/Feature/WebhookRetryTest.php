<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Modules\Webhook\App\Support\WebhookEventCatalog;
use Tests\TestCase;

final class WebhookRetryTest extends TestCase
{
    public function test_retry_contract_is_initial_attempt_plus_five_retries(): void
    {
        $this->assertSame(6, WebhookEventCatalog::MAX_AUTOMATIC_ATTEMPTS);
        $this->assertSame([60, 300, 1800, 7200, 43200], WebhookEventCatalog::RETRY_DELAYS_SECONDS);
    }
}
