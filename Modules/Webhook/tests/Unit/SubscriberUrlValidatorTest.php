<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Unit;

use Modules\Webhook\App\Exceptions\UnsafeWebhookUrlException;
use Modules\Webhook\App\Services\SubscriberUrlValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SubscriberUrlValidatorTest extends TestCase
{
    #[DataProvider('unsafeUrls')]
    public function test_rejects_unsafe_url_shapes(string $url): void
    {
        $this->expectException(UnsafeWebhookUrlException::class);
        (new FakeDnsValidator(['93.184.216.34']))->validate($url);
    }

    public function test_rejects_any_private_dns_answer(): void
    {
        $this->expectException(UnsafeWebhookUrlException::class);
        (new FakeDnsValidator(['93.184.216.34', '127.0.0.1']))->validate('https://example.com/hook');
    }

    public function test_returns_curl_resolution_pin_for_public_host(): void
    {
        $resolved = (new FakeDnsValidator(['93.184.216.34']))->resolvePinnedDestination('https://example.com/hook');

        self::assertSame('93.184.216.34', $resolved['ip']);
        self::assertSame(['example.com:443:93.184.216.34'], $resolved['curl'][CURLOPT_RESOLVE]);
    }

    public static function unsafeUrls(): array
    {
        return [
            ['http://example.com/hook'],
            ['https://user:pass@example.com/hook'],
            ['https://example.com:8443/hook'],
        ];
    }
}

final class FakeDnsValidator extends SubscriberUrlValidator
{
    public function __construct(private readonly array $addresses) {}

    protected function resolveHost(string $host): array
    {
        return $this->addresses;
    }
}
