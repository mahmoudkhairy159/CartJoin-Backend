<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Unit;

use Modules\GiftCard\App\Services\GiftCardCodeService;
use Tests\TestCase;

final class GiftCardCodeServiceTest extends TestCase
{
    public function test_raw_code_is_never_part_of_digest_or_mask(): void
    {
        $s = app(GiftCardCodeService::class);
        $raw = $s->generate();
        $this->assertNotSame($raw, $s->digest(1, $raw));
        $this->assertNotSame($raw, $s->masked($raw));
        $this->assertSame(64, strlen($s->digest(1, $raw)));
    }
}
