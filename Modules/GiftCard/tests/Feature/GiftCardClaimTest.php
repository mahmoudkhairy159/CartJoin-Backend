<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Modules\GiftCard\App\Services\GiftCardCodeService;
use Tests\TestCase;

final class GiftCardClaimTest extends TestCase
{
    public function test_digest_is_tenant_scoped_and_normalization_is_stable(): void
    {
        $service = app(GiftCardCodeService::class);
        $raw = 'gc-abcd-1234-efgh';
        $this->assertSame($service->digest(1, $raw), $service->digest(1, 'GCABCD1234EFGH'));
        $this->assertNotSame($service->digest(1, $raw), $service->digest(2, $raw));
    }
}
