<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\ShippingProvider\App\Carriers\BostaClient;
use RuntimeException;
use Tests\TestCase;

final class BostaClientTest extends TestCase
{
    public function test_booking_sends_the_exact_cash_amount_as_json_number(): void
    {
        config([
            'shippingprovider.bosta.enabled' => true,
            'shippingprovider.bosta.tenants' => '123',
            'shippingprovider.bosta.test_mode' => true,
            'shippingprovider.bosta.base_url' => 'https://app.bosta.co/api/v2',
        ]);
        Http::preventStrayRequests();
        $url = 'https://app.bosta.co/api/v2/deliveries?apiVersion=1';
        Http::fake([$url => Http::response([
            'success' => true,
            'data' => ['_id' => 'delivery-id', 'trackingNumber' => '00120', 'businessReference' => 'reference'],
        ])]);

        $response = app(BostaClient::class)->createDelivery(123, true, 'fixture-key', [
            'type' => 10, 'businessReference' => 'reference', 'uniqueBusinessReference' => 'reference',
        ], '342.10');

        self::assertSame('00120', $response['trackingNumber']);
        Http::assertSent(fn (Request $request): bool => $request->url() === $url
            && $request->hasHeader('Authorization', 'fixture-key')
            && str_contains($request->body(), '"cod":342.10'));
    }

    public function test_live_carrier_credentials_are_only_sent_to_the_canonical_endpoint(): void
    {
        config([
            'shippingprovider.bosta.base_url' => 'https://sandbox.bosta.co/api/v2',
            'shippingprovider.bosta.enabled' => true,
            'shippingprovider.bosta.tenants' => '123',
            'shippingprovider.bosta.test_mode' => false,
        ]);
        Http::fake();
        $this->expectException(RuntimeException::class);
        try {
            app(BostaClient::class)->delivery(123, false, 'fixture-key', '00120');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_http_client_does_not_infer_pre_collection_release_from_cancelled_lookup(): void
    {
        config([
            'shippingprovider.bosta.enabled' => true,
            'shippingprovider.bosta.tenants' => '123',
            'shippingprovider.bosta.test_mode' => false,
            'shippingprovider.bosta.base_url' => 'https://app.bosta.co/api/v2',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://app.bosta.co/api/v2/deliveries/business/00120' => Http::sequence()
            ->push(['success' => true, 'data' => ['state' => ['code' => 48]]])
            ->pushStatus(404)]);
        $client = app(BostaClient::class);

        self::assertFalse($client->returnPickupEvidence(123, 'fixture-key', '00120')->manualReleaseConfirmed);
        $this->expectException(RuntimeException::class);
        $client->returnPickupEvidence(123, 'fixture-key', '00120');
    }

    public function test_http_client_refuses_allowlisted_tenant_when_master_flag_is_disabled(): void
    {
        config([
            'shippingprovider.bosta.enabled' => false,
            'shippingprovider.bosta.tenants' => '123',
            'shippingprovider.bosta.test_mode' => true,
        ]);
        Http::preventStrayRequests();
        Http::fake([]);

        $this->expectExceptionMessage('Bosta transport is disabled for this tenant and mode.');
        try {
            app(BostaClient::class)->waybill(123, true, 'fixture-key', '00120');
        } finally {
            Http::assertNothingSent();
        }
    }
}
