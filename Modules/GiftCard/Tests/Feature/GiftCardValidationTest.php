<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Modules\GiftCard\App\Services\GiftCardCodeService;
use Tests\TestCase;

final class GiftCardValidationTest extends TestCase
{
    public function test_generated_codes_have_entropy_and_mask_safely(): void
    {
        $s = app(GiftCardCodeService::class);
        $codes = array_map(fn () => $s->generate(), range(1, 100));
        $this->assertCount(100, array_unique($codes));
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-••••-[A-Z0-9]{4}$/u', $s->masked($codes[0]));
    }
}
