<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Exceptions\GiftCardCaptureException;
use Modules\GiftCard\App\Services\GiftCardExpiryService;
use Modules\GiftCard\App\Services\GiftCardReconciliationService;
use Modules\GiftCard\App\Services\GiftCardRedemptionService;
use Modules\GiftCard\App\Services\GiftCardReservationService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class PhysicalTenderRetentionTest extends TestCase
{
    use CreatesGiftCardFixtures, RefreshDatabase;

    public function test_retained_test_handoff_keeps_reservation_and_card_liability_after_ttl_and_card_expiry(): void
    {
        $card = $this->giftCardFixture();
        $tenant = Tenant::withoutActiveScope()->findOrFail($card->tenant_id);
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'currency_id' => $card->currency_id, 'status' => OrderStatus::PROCESSING]);
        $service = app(GiftCardReservationService::class);
        $reservation = $service->reserve($tenant->id, $card->currency_id, '20.00', [new GiftCardApplicationData($card->public_id, '20.00')], 'physical-reserve', orderId: $order->id)->reservations[0];
        $reservation->update(['expires_at' => now()->subMinutes(15)]);
        $shipment = Shipment::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'status' => ShipmentStatus::PACKED]);
        ShipmentFulfillmentEvidence::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'shipment_id' => $shipment->id,
            'source' => ShipmentEvidenceSource::STORE_CONFIRMATION, 'source_reference' => 'test-retained', 'source_key' => hash('sha256', 'retained'),
            'payload_hash' => hash('sha256', 'retained'), 'status' => ShipmentStatus::DISPATCHED, 'is_test' => 1, 'recorded_at' => now()]);
        self::assertSame(0, $service->expireStale($tenant->id));
        $service->release($tenant->id, $reservation->id);
        self::assertSame(GiftCardReservationStatus::ACTIVE, $reservation->fresh()->status);
        try {
            app(GiftCardRedemptionService::class)->consume($tenant->id, $reservation->id, 'expired-capture');
            self::fail('Retained evidence must not reauthorize an expired gift-card reservation.');
        } catch (GiftCardCaptureException $exception) {
            self::assertSame('reservation_expired', $exception->reason);
        }
        $cartHold = $service->reserve($tenant->id, $card->currency_id, '10.00', [new GiftCardApplicationData($card->public_id, '10.00')], 'independent-cart')->reservations[0];
        $cartHold->update(['expires_at' => now()->subMinutes(15)]);
        $expired = collect(app(GiftCardReconciliationService::class)->observations($tenant->id))
            ->where('rule', 'reservation_expired_but_active')->pluck('evidence.reservation_id');
        self::assertSame([(int) $cartHold->id], $expired->all());
        self::assertSame(1, $service->expireStale($tenant->id, 1));
        self::assertSame(GiftCardReservationStatus::EXPIRED, $cartHold->fresh()->status);
        $card->update(['expires_at' => now()->subMinute()]);
        self::assertSame(0, app(GiftCardExpiryService::class)->expireDue($tenant->id));
        self::assertSame('100.00', (string) $card->fresh()->current_balance);
        self::assertSame(GiftCardStatus::ACTIVE, $card->fresh()->lifecycle_status);
        $unrelated = $this->giftCardFixture('30.00', ['tenant_id' => $tenant->id, 'expires_at' => now()->subMinute()]);
        self::assertSame(1, app(GiftCardExpiryService::class)->expireDue($tenant->id, 1));
        self::assertSame(GiftCardStatus::EXPIRED, $unrelated->fresh()->lifecycle_status);
    }

    public function test_cart_only_holds_still_expire_without_order_evidence_checks(): void
    {
        $card = $this->giftCardFixture();
        $service = app(GiftCardReservationService::class);
        $reservation = $service->reserve($card->tenant_id, $card->currency_id, '20.00', [new GiftCardApplicationData($card->public_id, '20.00')], 'cart-reserve')->reservations[0];
        $reservation->update(['expires_at' => now()->subMinute()]);
        self::assertSame(1, $service->expireStale($card->tenant_id));
        self::assertSame(GiftCardReservationStatus::EXPIRED, $reservation->fresh()->status);
        $card->update(['expires_at' => now()->subMinute()]);
        self::assertSame(1, app(GiftCardExpiryService::class)->expireDue($card->tenant_id));
        self::assertSame(GiftCardStatus::EXPIRED, $card->fresh()->lifecycle_status);
    }

    public function test_consumption_acquires_card_before_authoritative_reservation_read_and_keeps_expiry_policy(): void
    {
        $card = $this->giftCardFixture();
        $tenant = Tenant::withoutActiveScope()->findOrFail($card->tenant_id);
        app(TenantContextInterface::class)->initialize($tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'currency_id' => $card->currency_id]);
        $reservation = app(GiftCardReservationService::class)->reserve($tenant->id, $card->currency_id, '20.00',
            [new GiftCardApplicationData($card->public_id, '20.00')], 'consume-lock-order', orderId: $order->id)->reservations[0];
        $reads = [];
        DB::listen(function ($query) use (&$reads): void {
            if (! str_starts_with(strtolower($query->sql), 'select')) {
                return;
            }
            if (str_contains($query->sql, 'gift_card_reservations')) {
                $reads[] = 'reservation';
            } elseif (str_contains($query->sql, 'gift_cards')) {
                $reads[] = 'card';
            }
        });
        app(GiftCardRedemptionService::class)->consume($tenant->id, $reservation->id, 'consume-lock-order');
        $reservationReads = array_keys($reads, 'reservation', true);
        self::assertGreaterThanOrEqual(2, count($reservationReads));
        self::assertLessThan($reservationReads[1], array_search('card', $reads, true));
        self::assertSame(GiftCardReservationStatus::CONSUMED, $reservation->fresh()->status);
        self::assertSame('80.00', (string) $card->fresh()->current_balance);
    }

    public function test_suspended_card_preserves_authorized_balance_pending_finance_review(): void
    {
        $card = $this->giftCardFixture();
        $order = Order::factory()->create(['tenant_id' => $card->tenant_id, 'currency_id' => $card->currency_id]);
        $reservation = app(GiftCardReservationService::class)->reserve((int) $card->tenant_id, $card->currency_id, '20.00',
            [new GiftCardApplicationData($card->public_id, '20.00')], 'suspension-check', orderId: $order->id)->reservations[0];
        $card->update(['lifecycle_status' => GiftCardStatus::SUSPENDED]);

        try {
            app(GiftCardRedemptionService::class)->consume($card->tenant_id, $reservation->id, 'suspension-check');
            self::fail('A suspended card must remain under finance review.');
        } catch (GiftCardCaptureException $failure) {
            self::assertSame('unusable', $failure->reason);
        }

        self::assertSame('100.00', (string) $card->fresh()->current_balance);
        self::assertSame(GiftCardReservationStatus::ACTIVE, $reservation->fresh()->status);
    }
}
