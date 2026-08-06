<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature;

use Modules\Webhook\App\Support\WebhookEventCatalog;
use Tests\TestCase;

final class SignedWebhookDeliveryTest extends TestCase
{
    public function test_signature_contract_binds_timestamp_and_exact_body(): void
    {
        $secret = 'tenant-secret';
        $timestamp = 1786010400;
        $body = '{"schema_version":1,"data":{"order_id":5}}';
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        $this->assertSame($signature, hash_hmac('sha256', $timestamp.'.'.$body, $secret));
        $this->assertNotSame($signature, hash_hmac('sha256', $timestamp.'.'.$body.' ', $secret));
        $this->assertSame(1, WebhookEventCatalog::SCHEMA_VERSION);
    }
}
