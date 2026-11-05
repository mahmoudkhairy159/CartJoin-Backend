<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Modules\Currency\App\Models\Currency;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Http\Resources\Admin\Refund\RefundResource;
use Modules\Refund\App\Repositories\RefundRepository;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * The platform-admin refund projection: `RefundRepository::findGlobal()` +
 * `Admin\RefundResource`. These assert the *readable* embeds the detail screen
 * renders (order number, invoice number, payment provider, tenant/user/vendor
 * names, actor names, product names) instead of bare foreign keys.
 */
class AdminRefundResourceTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    private RefundServiceInterface $refunds;

    private RefundRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOrderCurrency();
        $this->setUpRefundFixtures();
        $this->refunds = app(RefundServiceInterface::class);
        $this->repository = app(RefundRepository::class);
    }

    /**
     * `BuildsRefundFixtures` hard-codes `currency_id => 1` and seeds no
     * `currencies` row — SQLite does not enforce the FK, so `order->currency`
     * resolved to null and the projection correctly emitted `currency => null`.
     * Every other suite sharing that trait ignores the currency, so the row is
     * seeded here rather than in the trait, which would change five other
     * fixtures for one assertion.
     *
     * `Currency::name` is an Astrotomic `$translatedAttributes` value living in
     * `currency_translations`, so it has to be written through
     * `translateOrNew()` — a plain `create(['name' => …])` would silently drop
     * it and leave the embed half-populated.
     */
    private function seedOrderCurrency(): void
    {
        $currency = Currency::query()->find(1);

        if ($currency === null) {
            $currency = new Currency;
            $currency->id = 1;
            $currency->code = 'EGP';
            $currency->symbol = 'E£';
            $currency->save();
        }

        $currency->translateOrNew(app()->getLocale())->name = 'Egyptian Pound';
        $currency->save();
    }

    /**
     * `resolve()`, never `toArray()`. `toArray()` is the *pre-filter*
     * representation: every `whenLoaded()` key is still present as a
     * `MissingValue` sentinel object. Only `resolve()` runs
     * `ConditionallyLoadsAttributes::filter()`, which strips them — so it is
     * the only entry point that produces the shape the client actually
     * receives, and the only one these assertions can trust.
     */
    private function resolved(int $refundId): array
    {
        $refund = $this->repository->findGlobal($refundId);

        $this->assertNotNull($refund);

        return (new RefundResource($refund))->resolve(Request::create('/'));
    }

    /**
     * The buyer must live in the ORDER's tenant. `createOrder()` otherwise
     * defaults to `User::factory()`, whose factory mints a brand-new tenant of
     * its own — a row shape that cannot occur in production (checkout always
     * creates the order under the buyer's tenant) and which the tenant global
     * scope then filters straight back out of the eager load, so `order.user`
     * resolves to null for reasons that have nothing to do with the resource.
     */
    private function createBuyer(): User
    {
        return User::factory()->create(['tenant_id' => $this->tenantId]);
    }

    public function test_show_embeds_readable_order_payment_tenant_and_actor(): void
    {
        $buyer = $this->createBuyer();
        $order = $this->createOrder('100.00', (int) $buyer->id);
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);
        $this->createPaidPayment($order, '100.00', PaymentGatewayProvider::BANK_TRANSFER);
        $admin = $this->makeTenantAdmin();

        $refund = $this->refunds->initiate($order, $this->linePayload($items), '100.00', $admin)[0];

        $payload = $this->resolved((int) $refund->id);

        // Back-compat: every pre-existing key survives.
        $this->assertSame((int) $refund->id, $payload['id']);
        $this->assertSame((int) $order->id, $payload['order_id']);
        $this->assertSame($this->tenantId, $payload['tenant_id']);
        $this->assertArrayHasKey('amount', $payload);
        $this->assertArrayHasKey('currency_id', $payload);

        // Readable order.
        $this->assertSame((int) $order->id, $payload['order']['id']);
        $this->assertSame($order->order_number, $payload['order']['order_number']);

        // Readable payment.
        $this->assertNotNull($payload['payment']);
        $this->assertSame(
            PaymentGatewayProvider::BANK_TRANSFER->value,
            $payload['payment']['provider'],
        );
        $this->assertNotEmpty($payload['payment']['provider_transaction_id']);

        // Owning tenant, name + plain-column fallback.
        $this->assertSame($this->tenantId, $payload['tenant']['id']);
        $this->assertArrayHasKey('name', $payload['tenant']);
        $this->assertSame($this->tenant->code, $payload['tenant']['code']);

        // Buyer through the order.
        $this->assertSame((int) $order->user_id, $payload['user']['id']);
        $this->assertArrayHasKey('email', $payload['user']);

        // Currency now rides along on show too (it used to be list-only).
        $this->assertSame((int) $order->currency_id, $payload['currency']['id']);

        // Actor carries a name alongside the morph reference.
        $this->assertSame((int) $admin->id, $payload['initiated_by']['id']);
        $this->assertSame($admin->getMorphClass(), $payload['initiated_by']['type']);
        $this->assertSame($admin->name, $payload['initiated_by']['name']);

        // Items carry the denormalised checkout snapshot.
        $line = $payload['items'][0];
        $this->assertSame((int) $items[0]->id, $line['order_item_id']);
        $this->assertSame((int) $items[0]->product_id, $line['product_id']);
        $this->assertSame($items[0]->product_name, $line['product_name']);
        $this->assertSame($items[0]->sku, $line['sku']);
        $this->assertArrayHasKey('variant_name', $line);

        // History entries name their actor too.
        $this->assertNotEmpty($payload['status_history']);
        $this->assertSame($admin->name, $payload['status_history'][0]['changed_by']['name']);
    }

    public function test_invoice_is_null_when_the_order_was_never_invoiced(): void
    {
        $order = $this->createOrder('50.00');
        $items = $this->createOrderItems($order, [['line_total' => '50.00']]);
        $this->createPaidPayment($order, '50.00');

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '50.00',
            $this->makeTenantAdmin(),
        )[0];

        $payload = $this->resolved((int) $refund->id);

        // `orders.invoice_id` is NULLABLE and there is no refunds.invoice_id —
        // the key is present but null rather than absent or a "#null" link.
        $this->assertArrayHasKey('invoice', $payload);
        $this->assertNull($payload['invoice']);
    }

    public function test_invoice_number_is_embedded_through_the_order(): void
    {
        $order = $this->createOrder('80.00');
        $items = $this->createOrderItems($order, [['line_total' => '80.00']]);
        $this->createPaidInvoicePayment([$order], '80.00');
        $order->refresh();

        $refund = $this->refunds->initiate(
            $order,
            $this->linePayload($items),
            '80.00',
            $this->makeTenantAdmin(),
        )[0];

        $payload = $this->resolved((int) $refund->id);

        $this->assertNotNull($payload['invoice']);
        $this->assertSame((int) $order->invoice_id, $payload['invoice']['id']);
        $this->assertNotEmpty($payload['invoice']['invoice_number']);
    }

    public function test_list_rows_embed_the_order_number(): void
    {
        $order = $this->createOrder('30.00');
        $items = $this->createOrderItems($order, [['line_total' => '30.00']]);
        $this->createPaidPayment($order, '30.00');
        $this->refunds->initiate($order, $this->linePayload($items), '30.00', $this->makeTenantAdmin());

        $row = $this->repository->listGlobal()->items()[0];

        $payload = (new RefundResource($row))->resolve(Request::create('/'));

        $this->assertSame($order->order_number, $payload['order']['order_number']);
        $this->assertArrayHasKey('currency', $payload);
        $this->assertArrayHasKey('tenant', $payload);
    }
}
