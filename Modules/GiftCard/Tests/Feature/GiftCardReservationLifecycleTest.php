<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Services\GiftCardReservationService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

final class GiftCardReservationLifecycleTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

    public function test_operation_replay_uses_the_same_tenant_and_key_without_creating_another_hold(): void
    {
        $service = app(GiftCardReservationService::class);
        $operations = app(GiftCardReservationRepositoryInterface::class);
        $first = $this->giftCardFixture();
        $second = $this->giftCardFixture();
        $reserve = fn ($card) => $service->reserve(
            (int) $card->tenant_id, (int) $card->currency_id, '20.00',
            [new GiftCardApplicationData((string) $card->public_id, '20.00')], 'shared-operation',
        )->reservations[0];

        $hold = $reserve($first);
        self::assertNull($operations->lockOperation((int) $second->tenant_id, 'shared-operation'));
        $other = $reserve($second);
        self::assertNotSame($hold->reservation_operation_id, $other->reservation_operation_id);
        self::assertSame($hold->id, $reserve($first)->id);
        self::assertSame($other->id, $reserve($second)->id);
        $this->assertDatabaseCount('gift_card_reservation_operations', 2);
        $this->assertDatabaseCount('gift_card_reservations', 2);
    }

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
