<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\GiftCard\App\Models\GiftCardReservation;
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

        // A second hold takes what is left rather than refusing outright: the
        // caller asked for 30 of a card with 20 available, so 20 is reserved
        // and the shortfall comes back as `remaining` for another tender to
        // cover. What must never happen is the two holds summing past the
        // card's balance.
        $result = $service->reserve((int) $card->tenant_id, (int) $card->currency_id, '30.00', [new GiftCardApplicationData((string) $card->public_id, '30.00')], 'second');

        $this->assertSame('20.00', $result->reservedTotal);
        $this->assertSame('10.00', $result->externalRemainder);
        $this->assertSame(
            '100.00',
            number_format((float) GiftCardReservation::query()->where('gift_card_id', $card->id)->sum('amount'), 2, '.', ''),
        );
    }
}
