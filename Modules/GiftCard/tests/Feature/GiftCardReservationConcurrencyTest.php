<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\GiftCard\App\Services\GiftCardReservationService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

final class GiftCardReservationConcurrencyTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

    public function test_reservations_never_exceed_current_balance(): void
    {
        $card = $this->giftCardFixture('100.00');
        $service = app(GiftCardReservationService::class);
        $service->reserve((int) $card->tenant_id, (int) $card->currency_id, '80.00', [new GiftCardApplicationData((string) $card->public_id, '80.00')], 'first');
        $this->expectException(ValidationException::class);
        $service->reserve((int) $card->tenant_id, (int) $card->currency_id, '30.00', [new GiftCardApplicationData((string) $card->public_id, '30.00')], 'second');
    }
}
