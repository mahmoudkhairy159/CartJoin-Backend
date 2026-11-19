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
        config(['shippingprovider.bosta.base_url' => 'https://app.bosta.co/api/v2']);
        Http::preventStrayRequests();
        $url = 'https://app.bosta.co/api/v2/deliveries?apiVersion=1';
        Http::fake([$url => Http::response([
            'success' => true,
            'data' => ['_id' => 'delivery-id', 'trackingNumber' => '00120', 'businessReference' => 'reference'],
        ])]);

        $response = app(BostaClient::class)->createDelivery('fixture-key', [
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
            'shippingprovider.bosta.test_mode' => false,
        ]);
        Http::fake();
        $this->expectException(RuntimeException::class);
        try {
            app(BostaClient::class)->delivery('fixture-key', '00120');
        } finally {
            Http::assertNothingSent();
        }
    }
}
