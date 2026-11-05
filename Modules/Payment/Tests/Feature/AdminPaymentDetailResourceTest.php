<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentDetailResource;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentResource;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Repositories\PaymentRepository;
use Modules\Refund\App\Models\Refund;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * Platform-admin payment SHOW payload — the enriched detail resource and the
 * eager-loading that backs it (`PaymentService::getPaymentGlobal()` is a pure
 * passthrough, so everything lives in `PaymentRepository::findByIdGlobal()`).
 */
class AdminPaymentDetailResourceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->tenant->translateOrNew('en')->name = 'Acme Marketplace';
        $this->tenant->save();

        $this->currency = Currency::factory()->usd()->create();
        $this->currency->translateOrNew('en')->name = 'US Dollar';
        $this->currency->save();
    }

    private function repository(): PaymentRepository
    {
        return app(PaymentRepository::class);
    }

    private function resolveDetail(Payment $payment): array
    {
        return (new PaymentDetailResource($this->repository()->findByIdGlobal((int) $payment->id)))
            ->resolve(request());
    }

    private function makeOrder(string $grandTotal, ?int $invoiceId = null, ?int $vendorId = null): Order
    {
        return Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'currency_id' => $this->currency->id,
            'grand_total' => $grandTotal,
            'invoice_id' => $invoiceId,
            'vendor_id' => $vendorId,
        ]);
    }

    private function makePayment(array $attributes = []): Payment
    {
        return Payment::factory()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'currency_id' => $this->currency->id,
            'provider' => PaymentGatewayProvider::COD,
            'status' => PaymentStatus::PAID,
            'amount' => '100.00',
            'refunded_amount' => '0.00',
        ], $attributes));
    }

    /**
     * The eager-load bug: `currencies` has no `name` column — it is an
     * Astrotomic translated attribute — so without `currency.translations`
     * the resource's `currency.name` was permanently null.
     */
    public function test_currency_name_is_resolved_on_show(): void
    {
        $order = $this->makeOrder('100.00');
        $payment = $this->makePayment(['order_id' => $order->id]);

        $resolved = $this->resolveDetail($payment);

        $this->assertSame('US Dollar', $resolved['currency']['name']);
        $this->assertSame('USD', $resolved['currency']['code']);
    }

    public function test_currency_name_is_resolved_on_the_list(): void
    {
        $order = $this->makeOrder('100.00');
        $this->makePayment(['order_id' => $order->id]);

        $paginator = $this->repository()->listGlobal([], 15);
        $resolved = (new PaymentResource($paginator->items()[0]))->resolve(request());

        $this->assertSame('US Dollar', $resolved['currency']['name']);
    }

    public function test_owning_tenant_is_embedded_with_its_translated_name(): void
    {
        $order = $this->makeOrder('100.00');
        $payment = $this->makePayment(['order_id' => $order->id]);

        $resolved = $this->resolveDetail($payment);

        $this->assertSame((int) $this->tenant->id, $resolved['tenant']['id']);
        $this->assertSame('Acme Marketplace', $resolved['tenant']['name']);
        $this->assertSame($this->tenant->code, $resolved['tenant']['code']);
    }

    public function test_refunds_are_listed_newest_first_with_a_bc_summed_total(): void
    {
        $order = $this->makeOrder('100.00');
        $payment = $this->makePayment([
            'order_id' => $order->id,
            'refunded_amount' => '30.10',
        ]);

        $first = Refund::factory()->create([
            'tenant_id' => $this->tenant->id,
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'currency_id' => $this->currency->id,
            'amount' => '10.05',
        ]);
        $second = Refund::factory()->create([
            'tenant_id' => $this->tenant->id,
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'currency_id' => $this->currency->id,
            'amount' => '20.05',
        ]);

        $resolved = $this->resolveDetail($payment);

        $this->assertSame(2, $resolved['refunds_count']);
        $this->assertSame(
            [(int) $second->id, (int) $first->id],
            array_map(static fn (array $row): int => (int) $row['id'], $resolved['refunds']->all()),
        );
        // Strings end to end — never floats.
        $this->assertSame('30.10', $resolved['refunds_total']);
        $this->assertIsString($resolved['refunds'][0]['amount']);
    }

    public function test_net_amount_is_charged_minus_refunded(): void
    {
        $order = $this->makeOrder('100.00');
        $payment = $this->makePayment([
            'order_id' => $order->id,
            'amount' => '100.00',
            'refunded_amount' => '30.10',
        ]);

        $resolved = $this->resolveDetail($payment);

        $this->assertSame('69.90', $resolved['net_amount']);
        $this->assertIsString($resolved['net_amount']);
    }

    public function test_a_payment_without_refunds_reports_a_zero_total(): void
    {
        $order = $this->makeOrder('100.00');
        $payment = $this->makePayment(['order_id' => $order->id]);

        $resolved = $this->resolveDetail($payment);

        $this->assertSame(0, $resolved['refunds_count']);
        $this->assertSame('0.00', $resolved['refunds_total']);
        $this->assertSame('100.00', $resolved['net_amount']);
    }

    public function test_an_order_level_payment_settles_exactly_its_own_order(): void
    {
        $order = $this->makeOrder('100.00', null, 7);
        $payment = $this->makePayment(['order_id' => $order->id]);

        $resolved = $this->resolveDetail($payment);

        $this->assertSame([(int) $order->id], $resolved['affected_order_ids']);
        $this->assertCount(1, $resolved['affected_orders']);
        $this->assertSame($order->order_number, $resolved['affected_orders'][0]['order_number']);
        $this->assertSame('100.00', $resolved['affected_orders'][0]['grand_total']);
        $this->assertSame(7, $resolved['affected_orders'][0]['vendor_id']);
    }

    public function test_an_invoice_level_payment_settles_every_child_order(): void
    {
        $invoice = Invoice::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => 1,
            'invoice_number' => 'INV-0001',
            'currency_id' => $this->currency->id,
            // `invoices.subtotal` is NOT NULL with no default.
            'subtotal' => '250.00',
            'grand_total' => '250.00',
            'status' => InvoiceStatus::cases()[0],
        ]);

        $a = $this->makeOrder('100.00', (int) $invoice->id);
        $b = $this->makeOrder('150.00', (int) $invoice->id);

        $payment = $this->makePayment([
            'order_id' => null,
            'invoice_id' => $invoice->id,
            'amount' => '250.00',
        ]);

        $resolved = $this->resolveDetail($payment);

        $this->assertSame([(int) $a->id, (int) $b->id], $resolved['affected_order_ids']);
        $this->assertCount(2, $resolved['affected_orders']);
        // The invoice rides along with its own status and money.
        $this->assertSame('INV-0001', $resolved['invoice']['invoice_number']);
        $this->assertSame('250.00', $resolved['invoice']['grand_total']);
        $this->assertArrayHasKey('status', $resolved['invoice']);
    }

    public function test_payment_intent_is_embedded_without_its_secrets(): void
    {
        $order = $this->makeOrder('100.00');

        $intent = PaymentIntent::create([
            'tenant_id' => $this->tenant->id,
            'order_id' => $order->id,
            'provider' => PaymentGatewayProvider::PAYMOB->value,
            'provider_intent_id' => 'pi_abc123',
            'amount' => '100.00',
            'currency_id' => $this->currency->id,
            'status' => PaymentIntentStatus::cases()[0],
            'client_secret_reference' => 'secret-ref-never-leaks',
            'metadata' => ['do' => 'not-leak'],
            'expires_at' => now()->addHour(),
        ]);

        $payment = $this->makePayment([
            'order_id' => $order->id,
            'payment_intent_id' => $intent->id,
        ]);

        $resolved = $this->resolveDetail($payment);
        $json = json_encode($resolved);

        $this->assertSame('pi_abc123', $resolved['payment_intent']['provider_intent_id']);
        $this->assertArrayNotHasKey('client_secret_reference', $resolved['payment_intent']);
        $this->assertArrayNotHasKey('metadata', $resolved['payment_intent']);
        $this->assertStringNotContainsString('secret-ref-never-leaks', $json);
        $this->assertStringNotContainsString('not-leak', $json);
    }

    public function test_confirmed_by_is_null_without_a_confirmer_and_carries_the_raw_morph_type_with_one(): void
    {
        $order = $this->makeOrder('100.00');

        $unconfirmed = $this->makePayment(['order_id' => $order->id]);
        $this->assertNull($this->resolveDetail($unconfirmed)['confirmed_by']);

        $confirmed = $this->makePayment([
            'order_id' => $order->id,
            'confirmed_by_type' => 'Modules\\Admin\\App\\Models\\Admin',
            'confirmed_by_id' => 4242,
        ]);

        $resolved = $this->resolveDetail($confirmed)['confirmed_by'];

        $this->assertSame('Modules\\Admin\\App\\Models\\Admin', $resolved['type']);
        $this->assertSame(4242, $resolved['id']);
        // Dangling morph target degrades to a null name, never an error.
        $this->assertNull($resolved['name']);
    }

    /**
     * The show-only keys must stay off the shared resource: `OrderResource`
     * and the payments list both embed `PaymentResource`, and `affected_orders`
     * is query-backed.
     */
    public function test_the_shared_list_resource_carries_no_show_only_keys(): void
    {
        $order = $this->makeOrder('100.00');
        $payment = $this->makePayment(['order_id' => $order->id]);

        $resolved = (new PaymentResource($payment->fresh()))->resolve(request());

        foreach (['affected_orders', 'affected_order_ids', 'refunds', 'refunds_total', 'net_amount', 'payment_intent', 'confirmed_by'] as $key) {
            $this->assertArrayNotHasKey($key, $resolved);
        }
    }
}
