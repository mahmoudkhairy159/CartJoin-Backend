<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\ShippingProvider\App\Carriers\DhlTrackingClient;
use Modules\ShippingProvider\App\Exceptions\DhlTrackingException;
use Tests\TestCase;

final class DhlTrackingClientTest extends TestCase
{
    public function test_matching_express_result_returns_only_normalized_status_and_time(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api-eu.dhl.com/track/shipments*' => Http::response([
            'shipments' => [[
                'id' => '1234567890',
                'service' => 'express',
                'status' => [
                    'statusCode' => 'transit',
                    'timestamp' => '2026-11-20T11:05:00+02:00',
                    'location' => ['address' => ['addressLocality' => 'Private address text']],
                ],
                'details' => ['receiver' => 'Private receiver detail'],
            ]],
        ])]);

        $result = app(DhlTrackingClient::class)->express('1234567890', 'fake-pilot-key');

        $this->assertSame(['status' => 'in_transit', 'occurred_at' => '2026-11-20T09:05:00+00:00'], $result);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->hasHeader('DHL-API-Key', 'fake-pilot-key')
            && str_contains($request->url(), 'trackingNumber=1234567890')
            && str_contains($request->url(), 'service=express')
            && ! str_contains($request->url(), 'fake-pilot-key'));
    }

    public function test_results_for_other_ids_or_dhl_divisions_are_rejected(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api-eu.dhl.com/track/shipments*' => Http::response([
            'shipments' => [
                ['id' => '1234567899', 'service' => 'express', 'status' => ['statusCode' => 'delivered']],
                ['id' => '1234567890', 'service' => 'parcel-de', 'status' => ['statusCode' => 'delivered']],
            ],
        ])]);

        try {
            app(DhlTrackingClient::class)->express('1234567890', 'fake-pilot-key');
            $this->fail('The lookup may not return a status from a different DHL record.');
        } catch (DhlTrackingException $exception) {
            $this->assertSame(404, $exception->statusCode);
        }
    }
}
