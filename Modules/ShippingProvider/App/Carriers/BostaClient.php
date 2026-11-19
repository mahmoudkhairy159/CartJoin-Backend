<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Carriers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class BostaClient
{
    public function createDelivery(string $key, array $payload, string $cod): array
    {
        if (! preg_match('/^(?:0|[1-9]\d{0,4})\.\d{2}$/D', $cod)) {
            throw new RuntimeException('Invalid carrier collection amount.');
        }
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $body = substr($json, 0, -1).',"cod":'.$cod.'}';
        $response = $this->request($key)->withBody($body, 'application/json')->post('/deliveries?apiVersion=1');

        return $this->data($response);
    }

    public function delivery(string $key, string $trackingNumber): array
    {
        $response = $this->request($key)->get('/deliveries/business/'.rawurlencode($trackingNumber));

        return $this->data($response);
    }

    public function waybill(string $key, string $trackingNumber): string
    {
        $response = $this->request($key)->post('/deliveries/mass-awb', [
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

    private function request(string $key): PendingRequest
    {
        $url = rtrim((string) config('shippingprovider.bosta.base_url'), '/');
        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || ! str_ends_with($parts['host'] ?? '', '.bosta.co')
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (! config('shippingprovider.bosta.test_mode', true) && $url !== 'https://app.bosta.co/api/v2')) {
            throw new RuntimeException('Bosta API host is invalid.');
        }

        return Http::baseUrl($url)->withHeader('Authorization', $key)->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(15);
    }

    private function data(\Illuminate\Http\Client\Response $response): array
    {
        $payload = $response->successful() ? $response->json() : null;
        if (! is_array($payload) || ($payload['success'] ?? false) !== true || ! is_array($payload['data'] ?? null)) {
            throw new RuntimeException('Bosta did not confirm the delivery operation.');
        }

        return $payload['data'];
    }
}
