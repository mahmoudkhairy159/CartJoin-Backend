<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Services\GiftCardReservationService;
use Modules\GiftCard\App\Services\GiftCardService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class GiftCardAdministrationTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

    public function test_staff_references_are_loaded_only_for_the_card_tenant(): void
    {
        $card = $this->giftCardFixture();
        $service = app(GiftCardServiceInterface::class);
        $detail = $service->showForTenant((int) $card->tenant_id, (string) $card->public_id);
        self::assertTrue($detail->relationLoaded('owner'));
        self::assertTrue($detail->relationLoaded('currency'));
        self::assertSame($card->currency_id, $detail->currency->id);

        $result = $service->staffResultForTenant((int) $card->tenant_id, $card);
        self::assertSame($card, $result);
        self::assertTrue($result->relationLoaded('owner'));
        self::assertTrue($result->relationLoaded('currency'));

        $this->expectException(NotFoundHttpException::class);
        $service->staffResultForTenant((int) $card->tenant_id + 1, $result);
    }

    public function test_wrong_tenant_public_id_is_not_found(): void
    {
        $card = $this->giftCardFixture();
        $this->expectException(NotFoundHttpException::class);
        app(GiftCardService::class)->showForTenant((int) $card->tenant_id + 999, (string) $card->public_id);
    }

    public function test_cancellation_rejects_an_active_authorization_without_freeing_its_value(): void
    {
        $card = $this->giftCardFixture();
        $reservation = app(GiftCardReservationService::class)->reserve($card->tenant_id, $card->currency_id,
            '20.00', [new GiftCardApplicationData($card->public_id, '20.00')], 'cancel-held')->reservations[0];
        try {
            app(GiftCardService::class)->cancel($card->tenant_id, $card->public_id);
            self::fail('An active authorization must prevent cancellation.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
        self::assertSame('100.00', (string) $card->fresh()->current_balance);
        self::assertSame(GiftCardReservationStatus::ACTIVE, $reservation->fresh()->status);
    }

    public function test_cancellation_without_active_authorizations_writes_off_value_once(): void
    {
        $card = $this->giftCardFixture();
        $cancelled = app(GiftCardService::class)->cancel($card->tenant_id, $card->public_id);
        self::assertSame(GiftCardStatus::CANCELLED, $cancelled->lifecycle_status);
        self::assertSame('0.00', (string) $cancelled->current_balance);
    }

    public function test_negative_adjustment_preserves_active_authorization_backing_and_replays_without_double_debit(): void
    {
        $card = $this->giftCardFixture();
        $reservation = app(GiftCardReservationService::class)->reserve($card->tenant_id, $card->currency_id,
            '20.00', [new GiftCardApplicationData($card->public_id, '20.00')], 'adjust-held')->reservations[0];
        $service = app(GiftCardService::class);
        try {
            $service->adjust($card->tenant_id, $card->public_id, '-90.00', 'unsafe adjustment', 'blocked');
            self::fail('An adjustment must not spend reserved backing.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
        self::assertSame('100.00', (string) $card->fresh()->current_balance);
        $service->adjust($card->tenant_id, $card->public_id, '-80.00', 'available-only adjustment', 'allowed');
        $service->adjust($card->tenant_id, $card->public_id, '-80.00', 'available-only adjustment', 'allowed');
        self::assertSame('20.00', (string) $card->fresh()->current_balance);
        self::assertSame(GiftCardReservationStatus::ACTIVE, $reservation->fresh()->status);
    }
}
