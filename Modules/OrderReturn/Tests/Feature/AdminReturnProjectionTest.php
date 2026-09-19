<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Http\Resources\Admin\OrderReturn\ReturnRequestResource;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\Payment;
use Tests\TestCase;

/**
 * The platform-admin *show* projection.
 *
 * `return_requests` carries nothing but soft foreign keys — no tenant name,
 * no order number, no invoice, no customer, no vendor, no money column at
 * all. This suite pins the resolved context the admin detail screen renders
 * from, and pins the two hops that have no FK of their own:
 * return → order → invoice, and return → refund_commands → refunds.
 *
 * It also pins what stays absent: this module still performs **no money
 * arithmetic**. Every figure below is verbatim from the row that owns it.
 */
class AdminReturnProjectionTest extends TestCase
{
    use BuildsReturnFixtures;
    use RefreshDatabase;

    private ReturnServiceInterface $returns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReturnFixtures();
        $this->returns = app(ReturnServiceInterface::class);
    }

    /** The exact eager-load set `Admin\OrderReturnController::show()` applies. */
    private const SHOW_RELATIONS = [
        'tenant',
        'items.orderItem',
        'shipments',
        'statusHistory',
        'statusHistory.changedBy',
        'order',
        'order.vendor',
        'order.currency',
        'order.user',
        'order.payments',
        'order.invoice',
        'invoice',
        'invoice.payments',
        'exchangeOrder',
        'approvedBy',
        'refunds',
    ];

    /**
     * A real, translated currency.
     *
     * `BuildsReturnFixtures::createDeliveredOrder()` hard-codes
     * `currency_id => 1` and nothing seeds a currency row, so the order's
     * `currency` relation resolves to null — fine for the suites that never
     * read it, useless for asserting that this projection resolves one.
     *
     * `Currency::name` is an Astrotomic translated attribute living in
     * `currency_translations`, so the translation is created explicitly: it is
     * exactly what a `currency:id,code` column projection would fail to
     * populate, and the reason the controller eager-loads the whole relation.
     */
    private function createTranslatedCurrency(string $code = 'EGP', string $name = 'Egyptian Pound'): Currency
    {
        $currency = Currency::factory()->create(['code' => $code, 'symbol' => 'E£']);
        $currency->translateOrNew(app()->getLocale())->name = $name;
        $currency->save();

        return $currency->fresh();
    }

    /**
     * A received return for a 100.00 line, with a paid order payment.
     *
     * @return array{return: ReturnRequest, orderItemId: int, productId: int, currency: Currency}
     */
    private function makeInspectedReturn(int $requested = 2, int $receivedQty = 2): array
    {
        [$product, $variant] = $this->createProductWithVariant();

        $currency = $this->createTranslatedCurrency();
        $order = $this->createDeliveredOrder('100.00');
        $order->forceFill(['currency_id' => $currency->id])->save();
        $item = $this->createOrderItems($order, [
            [
                'line_total' => '100.00',
                'quantity' => $requested,
                'product_id' => (int) $product->id,
                'variant_id' => (int) $variant->id,
            ],
        ])[0];
        $item->forceFill([
            'product_name' => 'Linen shirt',
            'variant_name' => 'Blue / M',
            'sku' => 'LIN-SHIRT-BL-M',
            'unit_price' => '50.00',
        ])->save();

        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::COD);

        $return = $this->returns->create(
            $order,
            [['order_item_id' => (int) $item->id, 'quantity' => $requested]],
            (int) $order->user_id,
            $this->tenantId,
        );

        $admin = $this->makeTenantAdmin();
        $this->returns->approve($return, $admin);
        $this->returns->markReceived($return->fresh(), [[
            'return_item_id' => (int) $return->items->first()->id,
            'quantity_received' => $receivedQty,
            'condition' => ReturnItemCondition::GOOD->value,
            'restock' => false,
        ]], $admin);

        return [
            'return' => $return->fresh(),
            'orderItemId' => (int) $item->id,
            'productId' => (int) $product->id,
            'currency' => $currency,
        ];
    }

    /**
     * The projection as it actually reaches the wire.
     *
     * `resolve()`, never `toArray()`: `toArray()` returns the *pre-filter*
     * array, in which every `whenLoaded`/`whenCounted` key is still present as
     * a `MissingValue` sentinel. Only `resolve()` runs
     * `ConditionallyLoadsAttributes::filter()`, which strips them — so
     * asserting against `toArray()` would silently pass on a resource whose
     * guards were broken, and fail on one whose guards work.
     *
     * @return array<string, mixed>
     */
    private function project(ReturnRequest $return): array
    {
        $return->load(self::SHOW_RELATIONS)
            ->loadCount(['items', 'shipments', 'statusHistory']);

        return (new ReturnRequestResource($return))->resolve(Request::create('/'));
    }

    public function test_show_projection_resolves_the_owning_tenant_order_and_customer(): void
    {
        $ctx = $this->makeInspectedReturn();
        $payload = $this->project($ctx['return']);

        $this->assertSame($this->tenantId, $payload['tenant']['id']);
        $this->assertSame($this->tenant->name, $payload['tenant']['name']);

        $order = $ctx['return']->order;
        $this->assertSame((int) $order->id, $payload['order']['id']);
        $this->assertSame($order->order_number, $payload['order']['order_number']);
        // Verbatim, never recomputed.
        $this->assertSame((string) $order->grand_total, $payload['order']['grand_total']);
        $this->assertSame((string) $order->refunded_total, $payload['order']['refunded_total']);

        $this->assertSame((int) $order->user_id, $payload['customer']['id']);
        $this->assertArrayHasKey('email', $payload['customer']);

        $this->assertSame((int) $order->currency_id, $payload['currency']['id']);
        $this->assertSame('EGP', $payload['currency']['code']);
        // The translated attribute resolves — proving the controller loads the
        // whole `order.currency` relation, not a `currency:id,code` projection.
        $this->assertSame('Egyptian Pound', $payload['currency']['name']);
    }

    /**
     * A null vendor is meaningful — the order is platform-owned. The key must
     * still be present so the client can say so explicitly instead of
     * rendering a dash of unknown meaning.
     */
    public function test_a_platform_owned_order_serializes_a_null_vendor_rather_than_omitting_the_key(): void
    {
        $payload = $this->project($this->makeInspectedReturn()['return']);

        $this->assertArrayHasKey('vendor', $payload);
        $this->assertNull($payload['vendor']);
    }

    /** Return → order → invoice, with no `return_requests.invoice_id` column. */
    public function test_the_invoice_is_reached_through_the_order(): void
    {
        $ctx = $this->makeInspectedReturn();
        $order = $ctx['return']->order;

        $invoice = Invoice::create([
            'tenant_id' => $this->tenantId,
            'invoice_number' => 'INV-2026-0001',
            'user_id' => $order->user_id,
            'currency_id' => $order->currency_id,
            'subtotal' => '100.00',
            'grand_total' => '100.00',
            'status' => InvoiceStatus::ISSUED->value,
            'issued_at' => now(),
        ]);
        $order->forceFill(['invoice_id' => $invoice->id])->save();

        $payload = $this->project($ctx['return']->fresh());

        $this->assertSame((int) $invoice->id, $payload['invoice']['id']);
        $this->assertSame('INV-2026-0001', $payload['invoice']['invoice_number']);
        $this->assertSame('100.00', $payload['invoice']['grand_total']);
    }

    /** A pre-invoicing order yields a present-but-null invoice, not an error. */
    public function test_an_order_without_an_invoice_serializes_a_null_invoice(): void
    {
        $payload = $this->project($this->makeInspectedReturn()['return']);

        $this->assertArrayHasKey('invoice', $payload);
        $this->assertNull($payload['invoice']);
    }

    /**
     * A checkout-originated payment carries `invoice_id` with `order_id` NULL,
     * so it hangs off the umbrella invoice. The projection falls back to it
     * rather than reporting "no payments" on a paid order.
     */
    public function test_payments_fall_back_to_the_invoice_when_the_order_has_none(): void
    {
        $ctx = $this->makeInspectedReturn();
        $order = $ctx['return']->order;

        // Drop the order-level payment so only the umbrella one remains.
        Payment::where('order_id', $order->id)->delete();

        $invoice = Invoice::create([
            'tenant_id' => $this->tenantId,
            'invoice_number' => 'INV-2026-0002',
            'user_id' => $order->user_id,
            'currency_id' => $order->currency_id,
            'subtotal' => '100.00',
            'grand_total' => '100.00',
            'status' => InvoiceStatus::PAID->value,
            'issued_at' => now(),
            'paid_at' => now(),
        ]);
        $order->forceFill(['invoice_id' => $invoice->id])->save();

        $umbrella = Payment::factory()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => null,
            'invoice_id' => $invoice->id,
            'provider' => PaymentGatewayProvider::COD,
            'amount' => '100.00',
            'currency_id' => $order->currency_id,
            'status' => \Modules\Payment\App\Enums\PaymentStatus::PAID,
            'provider_transaction_id' => 'txn-umbrella-'.$invoice->id,
            'paid_at' => now(),
            'refunded_amount' => '0.00',
        ]);

        $payload = $this->project($ctx['return']->fresh());
        $payments = json_decode(json_encode($payload['payments']), true);

        $this->assertCount(1, $payments);
        $this->assertSame((int) $umbrella->id, $payments[0]['id']);
    }

    /**
     * Return → refund_commands (`source_type = 'return'`) → refunds. The
     * relation is a real HasManyThrough precisely so it eager-loads.
     */
    public function test_refunds_are_reachable_through_the_refund_command_source(): void
    {
        $ctx = $this->makeInspectedReturn();

        $this->returns->issueRefund(
            $ctx['return'],
            ReturnRefundMethod::ORIGINAL_PAYMENT,
            $this->makeTenantAdmin(),
        );

        $payload = $this->project($ctx['return']->fresh());
        $refunds = json_decode(json_encode($payload['refunds']), true);

        $this->assertCount(1, $refunds);
        $this->assertSame((int) $ctx['return']->order_id, $refunds[0]['order_id']);
        // Refund owns the figure; this module never computes one.
        $this->assertIsString($refunds[0]['amount']);
    }

    /**
     * No refund issued yet — an empty array, never the order's unrelated
     * refunds (the relation is keyed on `refund_commands.source_id` with
     * `source_type = 'return'`, not on `order_id`).
     */
    public function test_a_return_with_no_issued_refund_serializes_an_empty_refunds_array(): void
    {
        $ctx = $this->makeInspectedReturn();

        $payload = $this->project($ctx['return']->fresh());
        $refunds = json_decode(json_encode($payload['refunds']), true);

        $this->assertSame([], $refunds);
    }

    /**
     * The order-line snapshot (`order_items`) is what makes a return line
     * readable. `line_total` is the ORIGINAL order line amount — this module
     * records no requested or approved refund figure.
     */
    public function test_return_lines_carry_the_order_item_snapshot_verbatim(): void
    {
        $ctx = $this->makeInspectedReturn();
        $payload = $this->project($ctx['return']);
        $line = json_decode(json_encode($payload['items']), true)[0];

        $this->assertSame($ctx['orderItemId'], $line['order_item_id']);
        $this->assertSame($ctx['productId'], $line['product_id']);
        $this->assertSame('Linen shirt', $line['product_name']);
        $this->assertSame('Blue / M', $line['variant_name']);
        $this->assertSame('LIN-SHIRT-BL-M', $line['sku']);
        $this->assertSame('100.00', $line['line_total']);
        $this->assertSame('50.00', $line['unit_price']);
    }

    public function test_only_integer_quantity_totals_are_computed(): void
    {
        $ctx = $this->makeInspectedReturn(requested: 3, receivedQty: 2);
        $payload = $this->project($ctx['return']->fresh());

        $this->assertSame(3, $payload['quantity_requested_total']);
        $this->assertSame(2, $payload['quantity_received_total']);
        $this->assertSame(1, $payload['items_count']);
        $this->assertSame(0, $payload['shipments_count']);
        $this->assertGreaterThan(0, $payload['status_history_count']);
    }

    /**
     * The resolved actor is additive: the raw morph columns stay, and `type`
     * is a snake_cased basename so the client's shared actor resolver matches
     * it — the PHP FQCN never crosses the wire in that field.
     */
    public function test_the_approver_is_resolved_to_a_name_without_leaking_the_class_name(): void
    {
        $ctx = $this->makeInspectedReturn();
        $payload = $this->project($ctx['return']->fresh());

        $this->assertSame('tenant_admin', $payload['approved_by']['type']);
        $this->assertNotNull($payload['approved_by']['name']);
        $this->assertStringNotContainsString('\\', (string) $payload['approved_by']['type']);
        $this->assertArrayHasKey('approved_by_type', $payload);
        $this->assertArrayHasKey('approved_by_id', $payload);
    }

    public function test_status_history_rows_resolve_the_actor_name_and_keep_the_raw_columns(): void
    {
        $ctx = $this->makeInspectedReturn();
        $payload = $this->project($ctx['return']->fresh());
        $rows = json_decode(json_encode($payload['status_history']), true);

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertArrayHasKey('changed_by_type', $row);
            $this->assertArrayHasKey('changed_by_id', $row);
            $this->assertArrayHasKey('changed_by_name', $row);
        }

        // The system-opened row has no actor — a null name, never a guess.
        $opened = collect($rows)->firstWhere('changed_by_id', null);
        if ($opened !== null) {
            $this->assertNull($opened['changed_by_name']);
        }
    }

    /** `exchange_order_id` is a real column and is now serialized. */
    public function test_the_exchange_order_is_serialized_when_present(): void
    {
        $ctx = $this->makeInspectedReturn();
        $exchange = $this->createDeliveredOrder('100.00', (int) $ctx['return']->order->user_id);

        $ctx['return']->forceFill(['exchange_order_id' => $exchange->id])->save();

        $payload = $this->project($ctx['return']->fresh());

        $this->assertSame((int) $exchange->id, $payload['exchange_order_id']);
        $this->assertSame((int) $exchange->id, $payload['exchange_order']['id']);
        $this->assertSame($exchange->order_number, $payload['exchange_order']['order_number']);
    }

    /** The list endpoint loads none of these relations — its shape is unchanged. */
    public function test_the_unloaded_projection_omits_every_added_relation_key(): void
    {
        $return = $this->makeInspectedReturn()['return'];
        $payload = (new ReturnRequestResource(
            ReturnRequest::query()->findOrFail($return->id),
        ))->resolve(Request::create('/'));

        foreach (['tenant', 'order', 'invoice', 'vendor', 'currency', 'customer', 'exchange_order', 'approved_by', 'payments', 'refunds', 'items_count'] as $key) {
            $this->assertArrayNotHasKey($key, $payload, "{$key} must not appear on an unloaded projection");
        }

        // The base contract is untouched.
        $this->assertArrayHasKey('return_number', $payload);
        $this->assertArrayHasKey('exchange_order_id', $payload);
    }
}
