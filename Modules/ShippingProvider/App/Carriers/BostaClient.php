<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Carriers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Modules\ShippingProvider\App\Contracts\BostaTransportInterface;
use Modules\ShippingProvider\App\DTOs\BostaReturnPickupEvidence;
use RuntimeException;

final readonly class BostaClient implements BostaTransportInterface
{
    public function __construct(private BostaTransportPolicy $policy) {}

    public function createDelivery(int $tenantId, bool $isTest, string $key, array $payload, string $cod): array
    {
        if (! preg_match('/^(?:0|[1-9]\d{0,4})\.\d{2}$/D', $cod)) {
            throw new RuntimeException('Invalid carrier collection amount.');
        }
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $body = substr($json, 0, -1).',"cod":'.$cod.'}';
        $response = $this->request($tenantId, $isTest, $key)->withBody($body, 'application/json')->post('/deliveries?apiVersion=1');

        return $this->data($response);
    }

    public function delivery(int $tenantId, bool $isTest, string $key, string $trackingNumber): array
    {
        $response = $this->request($tenantId, $isTest, $key)->get('/deliveries/business/'.rawurlencode($trackingNumber));

        return $this->data($response);
    }

    public function returnPickupEvidence(int $tenantId, string $key, string $trackingNumber): BostaReturnPickupEvidence
    {
        // The delivery lookup alone does not prove that a cancelled pickup never collected the parcel.
        return new BostaReturnPickupEvidence($this->delivery($tenantId, false, $key, $trackingNumber));
    }

    public function waybill(int $tenantId, bool $isTest, string $key, string $trackingNumber): string
    {
        $response = $this->request($tenantId, $isTest, $key)->post('/deliveries/mass-awb', [
            'trackingNumbers' => $trackingNumber,
            'requestedAwbType' => 'A6',
            'lang' => 'ar',
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Bosta rejected the waybill request.');
        }
        $body = $response->body();
        $json = $response->json();
        $encoded = is_string($json) ? $json : (is_array($json) ? ($json['data'] ?? '') : $body);
        $pdf = str_starts_with($body, '%PDF-') ? $body : (is_string($encoded) ? base64_decode($encoded, true) : false);
        if (! is_string($pdf) || strlen($pdf) > 5_000_000 || ! str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('Bosta did not return a valid waybill.');
        }

        return $pdf;
    }

    private function request(int $tenantId, bool $isTest, string $key): PendingRequest
    {
        if (! $this->policy->allows($tenantId, $isTest)) {
            throw new RuntimeException('Bosta transport is disabled for this tenant and mode.');
        }
        $url = rtrim((string) config('shippingprovider.bosta.base_url'), '/');
        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || ! str_ends_with($parts['host'] ?? '', '.bosta.co')
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (! config('shippingprovider.bosta.test_mode', true) && $url !== 'https://app.bosta.co/api/v2')) {
            throw new RuntimeException('Bosta API host is invalid.');
        }

        return Http::baseUrl($url)->withHeader('Authorization', $key)->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(15);
    }

    private function data(Response $response): array
    {
        $payload = $response->successful() ? $response->json() : null;
        if (! is_array($payload) || ($payload['success'] ?? false) !== true || ! is_array($payload['data'] ?? null)) {
            throw new RuntimeException('Bosta did not confirm the delivery operation.');
        }

        return $payload['data'];
    }
}
