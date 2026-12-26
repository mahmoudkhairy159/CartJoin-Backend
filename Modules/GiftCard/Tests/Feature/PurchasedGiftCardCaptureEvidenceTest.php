<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardDeliveryStatus;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardPurchaseStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCardDelivery;
use Modules\GiftCard\App\Models\GiftCardOffer;
use Modules\GiftCard\App\Models\GiftCardPurchase;
use Modules\GiftCard\App\Services\GiftCardPurchaseService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PurchasedGiftCardCaptureEvidenceTest extends TestCase
{
    use CreatesGiftCardFixtures, RefreshDatabase;

    public function test_verified_capture_activates_once_and_releases_delivery_for_the_scheduled_time(): void
    {
        Queue::fake();
        [$purchase, $payment, $delivery] = $this->purchaseWithFrozenCapture('75.00');
        $service = app(GiftCardPurchaseService::class);

        $service->captured($payment);
        $service->captured($payment);

        $purchase->refresh();
        $card = $purchase->card()->firstOrFail();
        $this->assertSame(GiftCardPurchaseStatus::ACTIVE, $purchase->status);
        $this->assertSame((int) $payment->id, (int) $purchase->payment_id);
        $this->assertSame(GiftCardStatus::ACTIVE, $card->lifecycle_status);
        $this->assertSame('75.00', $card->current_balance);
        $this->assertSame(1, $card->transactions()->where('entry_type', GiftCardTransactionType::ACTIVATION_CREDIT->value)->count());
        $this->assertSame(GiftCardDeliveryStatus::QUEUED, $delivery->refresh()->status);
        $this->assertSame($purchase->deliver_at->toISOString(), $delivery->available_at->toISOString());
    }

    public static function mismatchedPurchase(): array
    {
        return [
            'incorrect face value' => [['initial_balance' => '100.00'], []],
            'already funded before activation' => [['current_balance' => '25.00'], []],
            'regular merchandise order' => [[], ['is_gift_card_purchase' => 0]],
            'inconsistent order value' => [[], ['grand_total' => '100.00']],
        ];
    }

    #[DataProvider('mismatchedPurchase')]
    public function test_mismatched_purchase_requires_review_without_releasing_value(array $cardChanges, array $orderChanges): void
    {
        Queue::fake();
        [$purchase, $payment, $delivery] = $this->purchaseWithFrozenCapture('75.00');
        $card = $purchase->card()->firstOrFail();
        if ($cardChanges !== []) {
            $card->update($cardChanges);
        }
        if ($orderChanges !== []) {
            Order::findOrFail($purchase->order_id)->update($orderChanges);
        }
        app(GiftCardPurchaseService::class)->captured($payment);

        self::assertSame(GiftCardPurchaseStatus::REVIEW, $purchase->fresh()->status);
        self::assertSame($cardChanges['current_balance'] ?? '0.00', $card->fresh()->current_balance);
        self::assertFalse($card->transactions()->exists());
        self::assertNull($delivery->fresh()->available_at);
    }

    public function test_mislinked_purchase_review_does_not_suspend_an_unrelated_active_card(): void
    {
        Queue::fake();
        [$purchase, $payment] = $this->purchaseWithFrozenCapture('75.00');
        $card = $purchase->card()->firstOrFail();
        $card->update([
            'purchase_source_key' => 'gift-card-purchase:'.Str::uuid(),
            'lifecycle_status' => GiftCardStatus::ACTIVE,
            'activated_at' => now(),
            'current_balance' => '75.00',
        ]);

        app(GiftCardPurchaseService::class)->captured($payment);

        self::assertSame(GiftCardPurchaseStatus::REVIEW, $purchase->fresh()->status);
        self::assertSame(GiftCardStatus::ACTIVE, $card->fresh()->lifecycle_status);
        self::assertSame('75.00', $card->fresh()->current_balance);
    }

    public function test_a_vetoed_delivery_release_rolls_back_capture_and_activation(): void
    {
        Queue::fake();
        [$purchase, $payment, $delivery] = $this->purchaseWithFrozenCapture('75.00');
        GiftCardDelivery::updating(static fn (): bool => false);
        try {
            app(GiftCardPurchaseService::class)->captured($payment);
            self::fail('The purchase cannot complete when its delivery cannot be released.');
        } catch (\RuntimeException $error) {
            self::assertSame('Gift card record could not be saved.', $error->getMessage());
        }
        self::assertSame(GiftCardPurchaseStatus::PENDING_PAYMENT, $purchase->fresh()->status);
        self::assertSame('0.00', $purchase->card()->firstOrFail()->current_balance);
        self::assertNull($delivery->fresh()->available_at);
        $this->assertDatabaseCount('gift_card_transactions', 0);
    }

    public function test_replayed_chargeback_preserves_scoped_encrypted_evidence(): void
    {
        Queue::fake();
        [$purchase, $payment] = $this->purchaseWithFrozenCapture('75.00');
        $service = app(GiftCardPurchaseService::class);
        $service->captured($payment);
        $tenantId = (int) $purchase->tenant_id;
        foreach (['Case-123', 'case-123'] as $reference) {
            $service->reportChargeback($tenantId, $purchase->public_id, 7, $reference, 'Test dispute received');
        }
        $this->assertDatabaseCount('gift_card_purchase_reversals', 1);
        $repository = app(GiftCardPurchaseRepositoryInterface::class);
        $review = $repository->latestChargebackReview($tenantId, $purchase->id);
        self::assertSame(7, (int) $review->actor_id);
        self::assertNotSame('Case-123', $review->evidence_reference);
        self::assertSame('Case-123', decrypt($review->evidence_reference, false));
        self::assertTrue($repository->hasReversal($tenantId, $review->source_key));
        self::assertFalse($repository->hasReversal($tenantId + 1, $review->source_key));
        self::assertNull($repository->latestChargebackReview($tenantId + 1, $purchase->id));
        self::assertNull($repository->latestChargebackReview($tenantId, $purchase->id + 1));
        self::assertSame(GiftCardPurchaseStatus::REVIEW, $purchase->fresh()->status);
    }

    public function test_wrong_frozen_order_amount_creates_a_review_without_activating_value(): void
    {
        Queue::fake();
        [$purchase, $payment, $delivery] = $this->purchaseWithFrozenCapture('70.00');

        app(GiftCardPurchaseService::class)->captured($payment);

        $purchase->refresh();
        $card = $purchase->card()->firstOrFail();
        $this->assertSame(GiftCardPurchaseStatus::REVIEW, $purchase->status);
        $this->assertSame(GiftCardStatus::PENDING_PAYMENT, $card->lifecycle_status);
        $this->assertSame('0.00', $card->current_balance);
        $this->assertFalse($card->transactions()->exists());
        $this->assertNull($delivery->refresh()->available_at);
    }

    public function test_maintenance_denies_new_digital_purchases_and_keeps_existing_payment_available(): void
    {
        config(['giftcard.purchases_enabled' => true, 'tenancy.enabled' => true]);
        [$purchase] = $this->purchaseWithFrozenCapture('75.00');
        $data = [
            'offer_id' => GiftCardOffer::query()->whereKey($purchase->gift_card_offer_id)->value('public_id'),
            'recipient_email' => 'recipient@example.test',
            'billing_address_id' => 1,
            'payment_method' => 'paymob',
            'idempotency_key' => $purchase->idempotency_key,
        ];
        $purchase->update([
            'request_fingerprint' => hash('sha256', json_encode([
                (int) $purchase->user_id, $data['offer_id'], $data['recipient_email'], null, null, null, 1, 'paymob',
            ], JSON_THROW_ON_ERROR)),
        ]);
        $this->mock(PaymentInitiatorInterface::class)
            ->shouldReceive('initiate')->once()->withArgs(fn (Invoice $invoice, string $provider): bool => (int) $invoice->id === (int) $purchase->invoice_id && $provider === 'paymob')
            ->andReturn(new PaymentInitiationResult('pending'));

        app(StorefrontSettingsServiceInterface::class)->update(['maintenance_mode' => true], $purchase->tenant_id);
        $buyer = User::findOrFail($purchase->user_id);
        $this->withToken(auth('user-api')->login($buyer))->withHeader('X-Tenant-ID', (string) $purchase->tenant_id);
        $url = '/api/user/v1/gift-card-purchases';
        $this->postJson($url, [...$data, 'idempotency_key' => 'preparing-a-new-gift'])
            ->assertServiceUnavailable()->assertJsonPath('errors.code', 'storefront_maintenance');
        $this->postJson($url, $data)->assertCreated()->assertJsonPath('data.invoice_id', $purchase->invoice_id);
        $this->getJson($url.'/'.$purchase->public_id)->assertOk();
        $this->assertDatabaseCount('gift_card_purchases', 1);
    }

    /** @return array{GiftCardPurchase, Payment, GiftCardDelivery} */
    private function purchaseWithFrozenCapture(string $allocated): array
    {
        $purchaseId = (string) Str::uuid();
        $origin = 'gift-card-purchase:'.$purchaseId;
        $card = $this->giftCardFixture('75.00', [
            'card_type' => GiftCardType::PURCHASED->value,
            'lifecycle_status' => GiftCardStatus::PENDING_PAYMENT->value,
            'current_balance' => '0.00',
            'activated_at' => null,
            'purchase_source_key' => $origin,
        ]);
        $tenantId = (int) $card->tenant_id;
        $currencyId = (int) $card->currency_id;
        $buyer = User::factory()->create(['tenant_id' => $tenantId]);
        $invoice = Invoice::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $buyer->id,
            'invoice_number' => 'GC-CAPTURE-'.Str::random(10),
            'currency_id' => $currencyId,
            'subtotal' => '75.00',
            'grand_total' => '75.00',
            'status' => InvoiceStatus::ISSUED,
        ]);
        $order = Order::factory()->create([
            'tenant_id' => $tenantId,
            'user_id' => $buyer->id,
            'invoice_id' => $invoice->id,
            'currency_id' => $currencyId,
            'is_gift_card_purchase' => 1,
            'grand_total' => '75.00',
        ]);
        $item = $order->items()->create(['tenant_id' => $tenantId, 'product_name' => 'Digital gift card', 'quantity' => 1, 'unit_price' => '75.00']);
        $offer = GiftCardOffer::query()->create([
            'tenant_id' => $tenantId,
            'public_id' => (string) Str::uuid(),
            'currency_id' => $currencyId,
            'name' => 'Digital gift card',
            'amount' => '75.00',
            'status' => GiftCardPolicyStatus::ACTIVE,
        ]);
        $purchase = GiftCardPurchase::query()->create([
            'tenant_id' => $tenantId,
            'public_id' => $purchaseId,
            'gift_card_offer_id' => $offer->id,
            'gift_card_id' => $card->id,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'invoice_id' => $invoice->id,
            'user_id' => $buyer->id,
            'currency_id' => $currencyId,
            'amount' => '75.00',
            'status' => GiftCardPurchaseStatus::PENDING_PAYMENT,
            'deliver_at' => now()->addHour(),
            'expires_at' => now()->addDay(),
            'idempotency_key' => $origin,
            'request_fingerprint' => hash('sha256', $origin),
        ]);
        $delivery = GiftCardDelivery::query()->create([
            'tenant_id' => $tenantId,
            'gift_card_id' => $card->id,
            'public_id' => (string) Str::uuid(),
            'generation' => 1,
            'status' => GiftCardDeliveryStatus::QUEUED,
        ]);
        $intent = PaymentIntent::query()->create([
            'tenant_id' => $tenantId,
            'invoice_id' => $invoice->id,
            'currency_id' => $currencyId,
            'provider' => PaymentGatewayProvider::PAYMOB->value,
            'amount' => '75.00',
            'status' => PaymentIntentStatus::SUCCEEDED,
        ]);
        $intent->orderAllocations()->create([
            'tenant_id' => $tenantId,
            'order_id' => $order->id,
            'currency_id' => $currencyId,
            'external_amount' => $allocated,
            'wallet_amount' => '0.00',
            'gift_card_amount' => '0.00',
        ]);
        $payment = Payment::factory()->paymob()->paid()->create([
            'tenant_id' => $tenantId,
            'order_id' => null,
            'invoice_id' => $invoice->id,
            'payment_intent_id' => $intent->id,
            'currency_id' => $currencyId,
            'amount' => '75.00',
            'metadata' => ['has_order_allocations' => true],
        ]);

        return [$purchase, $payment, $delivery];
    }
}
