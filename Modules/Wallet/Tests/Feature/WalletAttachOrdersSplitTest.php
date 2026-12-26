<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cart\App\Contracts\CartContextInterface;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrdersData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureData;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderTenderLeg;
use Modules\Wallet\App\Enums\OrderWalletPaymentStatus;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletCartCommand;
use Modules\Wallet\App\Models\WalletHold;
use Modules\Wallet\App\Repositories\WalletHoldRepository;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;
use Tests\TestCase;

/**
 * `WalletCheckoutInterface::attachOrders()` — a multi-vendor checkout splits
 * the buyer's single cart hold into one child hold per order.
 *
 * The invariants under test are the ones that make the split safe for every
 * existing per-order consumer:
 *  - children sum exactly to the parent, so `held_balance` is untouched and
 *    the reconciliation check `sum(active holds) == held_balance` still holds;
 *  - each child is an ordinary ACTIVE hold with `order_id`, so the unchanged
 *    `capture()` / `releaseOrder()` work per order;
 *  - the parent is terminal (SPLIT) and no longer counts against held;
 *  - a replay is idempotent; a mismatched replay is a conflict, not a re-split.
 */
final class WalletAttachOrdersSplitTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    private Currency $currency;

    private WalletAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->currency = Currency::query()->create([
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'symbol' => '¤',
            'exchange_rate' => '1.000000',
            'is_active' => 1,
        ]);

        $this->account = WalletAccount::query()->create([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'currency_id' => $this->currency->id,
            'balance' => '100.00',
            'held_balance' => '0.00',
            'status' => WalletAccountStatus::ACTIVE->value,
            'lock_version' => 0,
            'last_activity_at' => now(),
        ]);
    }

    public function test_a_cart_hold_is_split_into_per_order_children_that_sum_to_the_parent(): void
    {
        $parent = $this->activeCartHold(cartId: 501, amount: '30.00');
        $this->assertSame(['amount' => '30.00', 'public_id' => $parent->public_id], $this->service()->cartHoldSummary($this->tenant->id, 501));
        $this->assertNull($this->service()->cartHoldSummary($this->tenant->id + 1, 501));

        $this->service()->attachOrders($this->splitData(cartId: 501, legs: [
            new WalletOrderTenderLeg(orderId: 9001, eligibleRemainder: '50.00', walletAmount: '20.00', externalAmount: '30.00'),
            new WalletOrderTenderLeg(orderId: 9002, eligibleRemainder: '15.00', walletAmount: '10.00', externalAmount: '5.00'),
        ]));

        // Parent is terminal and no longer active.
        $parent->refresh();
        $this->assertSame(WalletHoldStatus::SPLIT, $parent->status);
        $this->assertNull($this->service()->cartHoldSummary($this->tenant->id, 501));
        $this->assertTrue($parent->status->isTerminal());
        $this->assertFalse($parent->status->countsAgainstHeld());
        $this->assertSame([9001, 9002], array_map(
            fn (int $id): int => (int) WalletHold::query()->whereKey($id)->value('order_id'),
            $parent->metadata['split_into'],
        ));

        // Exactly two ACTIVE children, one per order, with the leg amounts.
        $children = WalletHold::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('status', WalletHoldStatus::ACTIVE->value)
            ->orderBy('order_id')
            ->get();
        $this->assertCount(2, $children);
        $this->assertSame(['20.00', '10.00'], $children->map(fn (WalletHold $h): string => (string) $h->amount)->all());
        $this->assertSame([9001, 9002], $children->map(fn (WalletHold $h): int => (int) $h->order_id)->all());
        foreach ($children as $child) {
            $this->assertSame((int) $parent->id, (int) $child->metadata['parent_hold_id']);
            $this->assertSame((int) $parent->cart_id, (int) $child->cart_id);
            $this->assertEquals($parent->expires_at, $child->expires_at);
        }

        // One RESERVED tender row per child, satisfying the tender equation.
        $payments = OrderWalletPayment::query()->where('tenant_id', $this->tenant->id)->orderBy('order_id')->get();
        $this->assertCount(2, $payments);
        foreach ($payments as $payment) {
            $this->assertSame(OrderWalletPaymentStatus::RESERVED, $payment->status);
            $this->assertSame(
                (string) $payment->eligible_remainder,
                bcadd((string) $payment->wallet_amount, (string) $payment->external_amount, 2),
            );
        }

        // The account's held projection did not move: children == parent.
        $this->account->refresh();
        $this->assertSame('30.00', (string) $this->account->held_balance);
        $this->assertSame(
            '30.00',
            app(WalletHoldRepository::class)->sumActiveHoldsForAccount((int) $this->tenant->id, (int) $this->account->id),
        );
    }

    public function test_a_leg_with_zero_wallet_amount_gets_no_child_hold(): void
    {
        $this->activeCartHold(cartId: 502, amount: '25.00');

        $this->service()->attachOrders($this->splitData(cartId: 502, legs: [
            new WalletOrderTenderLeg(orderId: 9101, eligibleRemainder: '25.00', walletAmount: '25.00', externalAmount: '0.00'),
            new WalletOrderTenderLeg(orderId: 9102, eligibleRemainder: '40.00', walletAmount: '0.00', externalAmount: '40.00'),
        ]));

        $this->assertSame(1, WalletHold::query()->where('status', WalletHoldStatus::ACTIVE->value)->count());
        $this->assertNull(OrderWalletPayment::query()->where('order_id', 9102)->first());
        $this->assertNotNull(OrderWalletPayment::query()->where('order_id', 9101)->first());
    }

    public function test_legs_that_do_not_sum_to_the_hold_are_refused_as_a_tender_mismatch(): void
    {
        $parent = $this->activeCartHold(cartId: 503, amount: '30.00');

        try {
            $this->service()->attachOrders($this->splitData(cartId: 503, legs: [
                new WalletOrderTenderLeg(orderId: 9201, eligibleRemainder: '50.00', walletAmount: '20.00', externalAmount: '30.00'),
                new WalletOrderTenderLeg(orderId: 9202, eligibleRemainder: '15.00', walletAmount: '5.00', externalAmount: '10.00'),
            ]));
            $this->fail('A 25.00 split of a 30.00 hold must be refused.');
        } catch (WalletStateConflictException $e) {
            $this->assertSame('wallet-tender-mismatch', $e->getErrorCode());
        }

        // Nothing was split: parent still ACTIVE, no children, no tender rows.
        $this->assertSame(WalletHoldStatus::ACTIVE, $parent->fresh()->status);
        $this->assertSame(1, WalletHold::query()->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame(0, OrderWalletPayment::query()->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame('30.00', (string) $this->account->fresh()->held_balance);
    }

    public function test_replaying_the_same_split_is_idempotent_and_a_different_split_conflicts(): void
    {
        $this->activeCartHold(cartId: 504, amount: '30.00');
        $legs = [
            new WalletOrderTenderLeg(orderId: 9301, eligibleRemainder: '50.00', walletAmount: '20.00', externalAmount: '30.00'),
            new WalletOrderTenderLeg(orderId: 9302, eligibleRemainder: '15.00', walletAmount: '10.00', externalAmount: '5.00'),
        ];

        $this->service()->attachOrders($this->splitData(cartId: 504, legs: $legs));
        $this->service()->attachOrders($this->splitData(cartId: 504, legs: $legs)); // replay

        $this->assertSame(3, WalletHold::query()->where('tenant_id', $this->tenant->id)->count()); // parent + 2, not 5
        $this->assertSame(2, OrderWalletPayment::query()->where('tenant_id', $this->tenant->id)->count());

        // Same orders, different amounts → conflict, never a silent re-split.
        $this->expectException(WalletIdempotencyConflictException::class);
        $this->service()->attachOrders($this->splitData(cartId: 504, legs: [
            new WalletOrderTenderLeg(orderId: 9301, eligibleRemainder: '50.00', walletAmount: '15.00', externalAmount: '35.00'),
            new WalletOrderTenderLeg(orderId: 9302, eligibleRemainder: '15.00', walletAmount: '15.00', externalAmount: '0.00'),
        ]));
    }

    /**
     * The point of the split: the unchanged per-order capture and release
     * paths now act on exactly one order's leg, so one vendor's order can be
     * paid while a sibling's is cancelled, and money moves only for that leg.
     */
    public function test_children_capture_and_release_independently_through_the_existing_per_order_paths(): void
    {
        Order::factory()->create(['id' => 9401, 'wallet_total' => '20.00', 'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id, 'currency_id' => $this->currency->id]);
        Order::factory()->create(['id' => 9402, 'wallet_total' => '10.00', 'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id, 'currency_id' => $this->currency->id]);
        app(TenantContextInterface::class)->initialize($this->tenant,
            Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->activeCartHold(cartId: 505, amount: '30.00');

        $this->service()->attachOrders($this->splitData(cartId: 505, legs: [
            new WalletOrderTenderLeg(orderId: 9401, eligibleRemainder: '50.00', walletAmount: '20.00', externalAmount: '30.00'),
            new WalletOrderTenderLeg(orderId: 9402, eligibleRemainder: '15.00', walletAmount: '10.00', externalAmount: '5.00'),
        ]));

        // Confirm order 9401 → its 20.00 leg is captured, nothing else.
        $capture = $this->service()->capture(new WalletCaptureData(
            tenantId: (int) $this->tenant->id,
            orderId: 9401,
            currencyId: (int) $this->currency->id,
            idempotencyKey: 'order-confirmed:9401',
            items: [['order_item_id' => 1, 'vendor_id' => null, 'line_amount' => '50.00', 'quantity' => 1]],
        ));
        $this->assertSame('20.00', $capture->capturedAmount);

        $this->account->refresh();
        $this->assertSame('80.00', (string) $this->account->balance);       // 100 − 20
        $this->assertSame('10.00', (string) $this->account->held_balance);  // only 9402's leg remains held

        // Cancel order 9402 → its 10.00 leg is released; 9401's capture is untouched.
        $this->service()->releaseOrder(new WalletOrderReleaseData(
            tenantId: (int) $this->tenant->id,
            orderId: 9402,
            idempotencyKey: 'order-cancelled:9402',
            reason: 'order-cancelled',
        ));

        $this->account->refresh();
        $this->assertSame('80.00', (string) $this->account->balance);
        $this->assertSame('0.00', (string) $this->account->held_balance);

        $this->assertSame(OrderWalletPaymentStatus::CAPTURED, OrderWalletPayment::query()->where('order_id', 9401)->first()->status);
        $this->assertSame(OrderWalletPaymentStatus::RELEASED, OrderWalletPayment::query()->where('order_id', 9402)->first()->status);
        $this->assertSame(WalletHoldStatus::CAPTURED, WalletHold::query()->where('order_id', 9401)->first()->status);
        $this->assertSame(WalletHoldStatus::RELEASED, WalletHold::query()->where('order_id', 9402)->first()->status);
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    public function test_a_positive_split_leg_requires_a_hold_or_an_existing_matching_receipt(): void
    {
        $this->expectException(WalletStateConflictException::class);
        $this->service()->attachOrders($this->splitData(507, [new WalletOrderTenderLeg(9701, '20.00', '10.00', '10.00')]));
    }

    private function cartCommandFixture(): array
    {
        $context = $this->createStub(CartContextInterface::class);
        $context->method('lockActiveCartId')->willReturn(508);
        $context->method('activePayableContext')->willReturn([
            'cart_id' => 508, 'currency_id' => $this->currency->id,
            'payable_remainder' => '19.99', 'quote_revision' => str_repeat('a', 64),
        ]);
        $this->app->instance(CartContextInterface::class, $context);
        $settings = $this->createStub(TenantSettingServiceInterface::class);
        $settings->method('walletSpendLimitPercent')->willReturn(25);
        $this->app->instance(TenantSettingServiceInterface::class, $settings);
        $service = $this->service();
        $tenant = (int) $this->tenant->id;
        $user = (int) $this->user->id;
        $input = ['currency_id' => $this->currency->id, 'use_maximum' => 1];
        $preview = $service->previewForUser($tenant, $user, $input);
        $command = $input + ['policy_checksum' => $preview->policyChecksum, 'quote_revision' => $preview->quoteRevision];

        return [$service, $tenant, $user, $input, $preview, $command];
    }

    public function test_rejected_command_receipt_rolls_back_the_wallet_hold(): void
    {
        [$service, $tenant, $user, , , $command] = $this->cartCommandFixture();
        WalletCartCommand::saving(static fn (): bool => false);

        try {
            $service->applyForUser($tenant, $user, 'rejected', $command);
            self::fail('A hold requires a durable command receipt.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Wallet cart receipt was not recorded.', $exception->getMessage());
        }
        self::assertSame('0.00', (string) $this->account->fresh()->held_balance);
        $this->assertDatabaseCount('wallet_holds', 0);
        $this->assertDatabaseCount('wallet_cart_commands', 0);
    }

    public function test_replayed_remove_cannot_release_a_replacement_and_spend_cap_rounds_down(): void
    {
        [$service, $tenant, $user, $input, $preview, $command] = $this->cartCommandFixture();
        self::assertSame('4.99', $preview->maximumWalletAmount);
        $first = $service->applyForUser($tenant, $user, 'first', $command);
        $service->removeForUser($tenant, $user, 'remove-first', $first->holdPublicId);
        $newPreview = $service->previewForUser($tenant, $user, $input);
        self::assertNotSame($preview->policyChecksum, $newPreview->policyChecksum);
        $second = $service->applyForUser($tenant, $user, 'second', [...$command, 'policy_checksum' => $newPreview->policyChecksum]);
        self::assertNotSame($first->holdPublicId, $second->holdPublicId);
        self::assertSame(['released' => true], $service->removeForUser($tenant, $user, 'remove-first', $first->holdPublicId));
        self::assertEquals($first, $service->applyForUser($tenant, $user, 'first', $command));
        self::assertSame('4.99', (string) $this->account->fresh()->held_balance);
        self::assertSame($second->holdPublicId, app(WalletHoldRepository::class)->findActiveForCart($tenant, 508)->public_id);

        $this->expectException(WalletStateConflictException::class);
        $service->applyForUser($tenant, $user, 'stale-replacement', $command);
    }

    public function test_checkout_requires_the_active_hold_generation_presented_by_the_customer(): void
    {
        $hold = $this->activeCartHold(510, '10.00');
        $service = $this->service();
        DB::transaction(fn () => $service->assertExpectedCartHold(
            $this->tenant->id, $this->user->id, $this->currency->id, 510, $hold->public_id,
        ));
        $this->expectException(WalletStateConflictException::class);
        DB::transaction(fn () => $service->assertExpectedCartHold(
            $this->tenant->id, $this->user->id, $this->currency->id, 510, null,
        ));
    }

    public function test_checkout_rejects_a_shipping_quote_change_before_creating_tenders(): void
    {
        $hold = $this->activeCartHold(509, '20.00');
        $hold->update(['metadata' => ['quote_revision' => 'original', 'shipping_method_id' => 3, 'eligible_remainder' => '30.00']]);
        $this->expectException(WalletStateConflictException::class);
        $this->service()->attachOrders($this->splitData(509, [new WalletOrderTenderLeg(9801, '30.00', '20.00', '10.00')]));
    }

    private function service(): WalletCheckoutInterface
    {
        return app(WalletCheckoutInterface::class);
    }

    /**
     * An ACTIVE cart hold in the state reserve() leaves it: the hold row
     * plus the account's held projection bumped by its amount.
     */
    private function activeCartHold(int $cartId, string $amount): WalletHold
    {
        $hold = WalletHold::query()->create([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->id,
            'wallet_account_id' => $this->account->id,
            'currency_id' => $this->currency->id,
            'amount' => $amount,
            'status' => WalletHoldStatus::ACTIVE->value,
            'idempotency_key' => 'cart-hold:'.$cartId,
            'source_event_key' => SourceEventKeyBuilder::holdReserve((int) $this->tenant->id, $cartId, 'attempt-'.$cartId),
            'payload_hash' => SourceEventKeyBuilder::payloadHash('fixture|'.$cartId),
            'cart_id' => $cartId,
            'payment_attempt_key' => 'attempt-'.$cartId,
            'expires_at' => now()->addMinutes(30),
        ]);

        $this->account->forceFill(['held_balance' => bcadd((string) $this->account->held_balance, $amount, 2)])->save();

        return $hold;
    }

    /**
     * @param  list<WalletOrderTenderLeg>  $legs
     */
    private function splitData(int $cartId, array $legs): WalletAttachOrdersData
    {
        $canonical = implode('|', array_map(
            static fn (WalletOrderTenderLeg $leg): string => "{$leg->orderId}:{$leg->eligibleRemainder}:{$leg->walletAmount}:{$leg->externalAmount}",
            $legs,
        ));

        return new WalletAttachOrdersData(
            tenantId: (int) $this->tenant->id,
            userId: (int) $this->user->id,
            cartId: $cartId,
            currencyId: (int) $this->currency->id,
            legs: $legs,
            idempotencyKey: 'order-wallet-split:'.$cartId,
            payloadHash: SourceEventKeyBuilder::payloadHash('split|'.$cartId.'|'.$canonical),
            paymentAttemptKey: 'attempt-'.$cartId,
            correlationId: 'attempt-'.$cartId,
        );
    }
}
