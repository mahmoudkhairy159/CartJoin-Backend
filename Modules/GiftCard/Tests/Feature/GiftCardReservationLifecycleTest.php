<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Services\GiftCardReservationService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

final class GiftCardReservationLifecycleTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

    public function test_release_is_idempotent(): void
    {
        $card = $this->giftCardFixture();
        $s = app(GiftCardReservationService::class);
        $r = $s->reserve((int) $card->tenant_id, (int) $card->currency_id, '20.00', [new GiftCardApplicationData((string) $card->public_id, '20.00')], 'release')->reservations[0];
        $s->release((int) $card->tenant_id, (int) $r->id);
        $again = $s->release((int) $card->tenant_id, (int) $r->id);
        $this->assertSame(GiftCardReservationStatus::RELEASED, $again->status);
    }
}
