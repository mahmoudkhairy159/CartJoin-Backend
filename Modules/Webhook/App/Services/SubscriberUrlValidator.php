<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Services;

use Modules\Webhook\App\Exceptions\UnsafeWebhookUrlException;

class SubscriberUrlValidator
{
    /** @return array{host:string,port:int,ip:string,curl:array<int,array<int,string>>} */
    public function resolvePinnedDestination(string $url): array
    {
        $parts = parse_url($url);

        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])) {
            throw new UnsafeWebhookUrlException(__('webhook::app.errors.unsafe-url'));
        }

        $port = (int) ($parts['port'] ?? 443);
        if ($port !== 443) {
            throw new UnsafeWebhookUrlException(__('webhook::app.errors.unsafe-port'));
        }

        $authority = strtolower((string) $parts['host']);
        $host = trim($authority, '[]');
        if (! filter_var($host, FILTER_VALIDATE_IP)
            && (! preg_match('/\A[a-z0-9.-]+\z/D', $host) || str_ends_with($host, '.'))) {
            throw new UnsafeWebhookUrlException(__('webhook::app.errors.unsafe-url'));
        }
        $addresses = $this->resolveHost($host);
        if ($addresses === []) {
            throw new UnsafeWebhookUrlException(__('webhook::app.errors.unresolved-host'));
        }

        foreach ($addresses as $address) {
            if (! $this->isPublicAddress($address)) {
                throw new UnsafeWebhookUrlException(__('webhook::app.errors.private-address'));
            }
        }

        sort($addresses, SORT_STRING);
        $ip = $addresses[0];
        $pinnedAddress = str_contains($ip, ':') ? '['.$ip.']' : $ip;

        return [
            'host' => $authority,
            'port' => $port,
            'ip' => $ip,
            'curl' => filter_var($host, FILTER_VALIDATE_IP)
                ? []
                : [CURLOPT_RESOLVE => [sprintf('%s:%d:%s', $host, $port, $pinnedAddress)]],
        ];
    }

    public static function origin(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && strlen($host) <= 247 ? 'https://'.strtolower($host) : null;
    }

    public function validate(string $url): void
    {
        $this->resolvePinnedDestination($url);
    }

    /** @return list<string> */
    protected function resolveHost(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $addresses = [];
        $records = dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                $address = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($address)) {
                    $addresses[] = $address;
                }
            }
        }

        return array_values(array_unique($addresses));
    }

    private function isPublicAddress(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
