<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Support;

/** One policy for submitted origins and persisted public projections. */
final class DiscoveryOrigin
{
    public static function allows(string $origin): bool
    {
        $parts = parse_url($origin);
        if (! $parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || (isset($parts['path']) && trim($parts['path'], '/') !== '')) {
            return false;
        }
        $host = strtolower($parts['host']);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
            return app()->environment(['local', 'testing']) && in_array($scheme, ['http', 'https'], true);
        }
        $address = trim($host, '[]');
        $isIp = filter_var($address, FILTER_VALIDATE_IP) !== false;
        // Use the same public address policy as webhook subscribers on every PHP runtime.
        if (($isIp && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false)
            || (! $isIp && preg_match('/^(?:[0-9.]+|0x[0-9a-f]+)$/i', $address))) {
            return false;
        }

        // Never treat localhost lookalikes/subdomains as the exact loopback exception.
        return $scheme === 'https' && ! str_ends_with($host, '.localhost');
    }
}
