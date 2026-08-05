<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Unit;

use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use PHPUnit\Framework\TestCase;

final class GiftCardStateAndMoneyTest extends TestCase
{
    public function test_enums_expose_standard_helpers(): void
    {
        $this->assertTrue(GiftCardStatus::isValidValue(3));
        $this->assertSame(GiftCardStatus::ACTIVE, GiftCardStatus::fromKey('active'));
        $this->assertContains('RESTORATION_CREDIT', GiftCardTransactionType::getNames());
        $this->assertSame('10.00', bcadd('7.35', '2.65', 2));
    }
}
