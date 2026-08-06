<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Unit;

use Modules\Webhook\App\Services\SubscriberUrlValidator;

final class FakeDnsValidator extends SubscriberUrlValidator
{
    public function __construct(private readonly array $addresses) {}

    protected function resolveHost(string $host): array
    {
        return $this->addresses;
    }
}
