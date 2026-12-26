<?php

declare(strict_types=1);

namespace Modules\User\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\App\Models\Admin;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * scenarioA6 — acceptance: deleting a signup-origin tenant through the real
 * admin API must preserve the central customer's identity, the other shop's
 * commerce, and that shop's sign-in/invoice access.
 *
 * The origin tenant has no commerce of its own. After the admin archives
 * it, deletion retains users.tenant_id (signup attribution only) as NULL,
 * the tenantB storefront relationship and its invoice/order/payment ledger
 * rows survive untouched, and a fresh login at tenantB still works.
 *
 * The invoice/order/payment rows below are initial fixture money snapshots
 * for deletion-time comparison only — this test does not claim a provider
 * capture or a live checkout.
 *
 * Isolated SQLite connection (explicit migration, foreign keys ON) so the
 * deletion runs real transactions and genuine deletion listeners — the
 * tenant is never deleted with silenced or faked events, and RefreshDatabase
 * cannot hide the persisted afterCommit behaviour.
 */
final class CentralCustomerOriginServiceDeletionTest extends TestCase
{
    private const BUYER_PASSWORD = 'CentralCustomer@123';

    private const BUYER_EMAIL = 'origin-deletion-buyer@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true]);
        config(['database.connections.origin_deletion' => array_merge(config('database.connections.sqlite'), [
            'database' => ':memory:', 'foreign_key_constraints' => true,
        ])]);
        DB::setDefaultConnection('origin_deletion');
        $this->artisan('migrate', ['--database' => 'origin_deletion', '--force' => true])->assertExitCode(0);
        Schema::enableForeignKeyConstraints();
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        DB::purge('origin_deletion');
        DB::setDefaultConnection('sqlite');
        parent::tearDown();
    }

    public function test_admin_api_deletion_of_signup_origin_tenant_preserves_central_identity_other_store_commerce_and_access(): void
    {
        // ── Fixture: signup-origin tenant A, other shop B, central buyer ──
        $origin = Tenant::factory()->create();
        $originId = (int) $origin->id;
        $store = Tenant::factory()->create();
        $storeId = (int) $store->id;

        // Signup at A stamps users.tenant_id; UserObserver::created opens the
        // (A, buyer) storefront relationship that same attribution implies.
        $customer = User::factory()->create([
            'tenant_id' => $originId,
            'email' => self::BUYER_EMAIL,
            'phone' => null,
            'password' => self::BUYER_PASSWORD,
            'is_active' => 1,
            'blocked' => 0,
        ]);
        $customerId = (int) $customer->id;

        // tenantB's own storefront relationship for this buyer.
        DB::table('tenant_customers')->insert([
            'tenant_id' => $storeId, 'user_id' => $customerId,
            'is_active' => 1, 'blocked' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        self::assertSame(1, (int) DB::scalar('PRAGMA foreign_keys'));
        self::assertDatabaseHas('tenant_customers', ['tenant_id' => $originId, 'user_id' => $customerId]);

        $currency = Currency::factory()->usd()->create();

        // tenantB commerce: one settled umbrella invoice, its vendor-split
        // child order, and the payment settled against the invoice. Factory
        // initial money snapshots — not a claim of provider capture.
        $invoice = Invoice::create([
            'tenant_id' => $storeId,
            'invoice_number' => 'INV-ORIGIN-DEL-0001',
            'series' => 'standard',
            'user_id' => $customerId,
            'currency_id' => $currency->id,
            'subtotal' => '129.50',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => '129.50',
            'tax_rate' => '0.00',
            'status' => InvoiceStatus::PAID,
            'issued_at' => now(),
            'paid_at' => now(),
        ]);
        $invoiceId = (int) $invoice->id;

        $order = Order::factory()->paid()->create([
            'tenant_id' => $storeId,
            'user_id' => $customerId,
            'invoice_id' => $invoiceId,
            'currency_id' => $currency->id,
            'subtotal' => '129.50',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => '129.50',
            'payment_status' => OrderPaymentStatus::PAID->value,
        ]);
        $orderId = (int) $order->id;

        $payment = Payment::factory()->paid()->create([
            'tenant_id' => $storeId,
            'order_id' => $orderId,
            'invoice_id' => $invoiceId,
            'amount' => '129.50',
            'currency_id' => $currency->id,
        ]);
        $paymentId = (int) $payment->id;

        // Exact seeded balances before any deletion (decimal:2 model casts).
        self::assertSame('129.50', (string) Invoice::query()->findOrFail($invoiceId)->grand_total);
        self::assertSame('129.50', (string) Order::query()->findOrFail($orderId)->grand_total);
        self::assertSame('129.50', (string) Payment::query()->findOrFail($paymentId)->amount);

        $userBefore = DB::table('users')->where('id', $customerId)->first();
        $relationshipBefore = DB::table('tenant_customers')->where('tenant_id', $storeId)->where('user_id', $customerId)->first();
        $invoiceBefore = DB::table('invoices')->where('id', $invoiceId)->first();
        $orderBefore = DB::table('orders')->where('id', $orderId)->first();
        $paymentBefore = DB::table('payments')->where('id', $paymentId)->first();

        // ── Act: genuine platform-admin deletion through the actual API ──
        $admin = Admin::factory()->superAdmin()->create();
        Auth::forgetGuards();

        $url = '/api/admin/v1/tenants/'.$originId;
        $blocked = $this->actingAs($admin, 'admin-api')->deleteJson($url)
            ->assertConflict()->assertJsonPath('errors.code', 'deletion_blocked')
            ->assertJsonPath('errors.blockers', ['active_tenant']);
        self::assertDatabaseHas('tenants', ['id' => $originId, 'is_active' => 1]);

        $this->postJson($url.'/lifecycle', [
            'action' => 'archive',
            'reason' => 'Close the signup store before deletion',
            'expected_version' => $blocked->json('errors.lifecycle_version'),
        ])->assertOk()->assertJsonPath('data.lifecycle_state', 'archived');

        $delete = $this->deleteJson($url);
        $delete->assertStatus(200)->assertJsonPath('success', true);
        Auth::forgetGuards();

        // ── Origin tenant removed ──
        self::assertFalse(DB::table('tenants')->where('id', $originId)->exists());
        self::assertTrue(DB::table('tenants')->where('id', $storeId)->exists());

        // ── Central identity survives with approved NULL retention ──
        $userAfter = DB::table('users')->where('id', $customerId)->first();
        self::assertNotNull($userAfter);
        self::assertSame($originId, (int) $userBefore->tenant_id, 'Precondition: signup origin was tenant A.');
        self::assertNull($userAfter->tenant_id, 'Origin deletion must retain the account with NULL origin.');
        self::assertSame((int) $userBefore->id, (int) $userAfter->id);
        self::assertSame($userBefore->email, $userAfter->email);
        self::assertSame($userBefore->username, $userAfter->username);
        self::assertSame($userBefore->password, $userAfter->password, 'Credentials must survive unchanged.');
        self::assertSame((int) $userBefore->is_guest, (int) $userAfter->is_guest);
        self::assertSame((int) $userBefore->is_active, (int) $userAfter->is_active);
        self::assertSame((int) $userBefore->blocked, (int) $userAfter->blocked);
        self::assertNull($userAfter->deleted_by_user_at);

        // ── tenantB relationship intact; origin relationship cascaded away ──
        self::assertDatabaseMissing('tenant_customers', ['tenant_id' => $originId, 'user_id' => $customerId]);
        $relationshipAfter = DB::table('tenant_customers')->where('tenant_id', $storeId)->where('user_id', $customerId)->first();
        self::assertNotNull($relationshipAfter);
        self::assertSame((int) $relationshipBefore->id, (int) $relationshipAfter->id);
        self::assertSame((int) $relationshipBefore->is_active, (int) $relationshipAfter->is_active);
        self::assertSame((int) $relationshipBefore->blocked, (int) $relationshipAfter->blocked);

        // ── tenantB commerce ledger: identities and exact balances unchanged ──
        $invoiceAfter = DB::table('invoices')->where('id', $invoiceId)->first();
        $orderAfter = DB::table('orders')->where('id', $orderId)->first();
        $paymentAfter = DB::table('payments')->where('id', $paymentId)->first();
        self::assertNotNull($invoiceAfter);
        self::assertNotNull($orderAfter);
        self::assertNotNull($paymentAfter);

        foreach (['tenant_id', 'invoice_number', 'series', 'user_id', 'currency_id', 'status'] as $column) {
            self::assertSame($invoiceBefore->{$column}, $invoiceAfter->{$column}, "invoices.{$column} must be unchanged.");
        }
        self::assertSame($storeId, (int) $invoiceAfter->tenant_id);
        foreach (['subtotal', 'discount_total', 'tax_total', 'shipping_total', 'grand_total'] as $column) {
            self::assertSame(0, bccomp((string) $invoiceBefore->{$column}, (string) $invoiceAfter->{$column}, 2), "invoices.{$column} must keep its exact decimal balance.");
        }

        foreach (['tenant_id', 'invoice_id', 'user_id', 'order_number', 'status', 'payment_status', 'currency_id'] as $column) {
            self::assertSame($orderBefore->{$column}, $orderAfter->{$column}, "orders.{$column} must be unchanged.");
        }
        self::assertSame($invoiceId, (int) $orderAfter->invoice_id);
        foreach (['subtotal', 'grand_total', 'payable_total'] as $column) {
            self::assertSame(0, bccomp((string) $orderBefore->{$column}, (string) $orderAfter->{$column}, 2), "orders.{$column} must keep its exact decimal balance.");
        }

        foreach (['tenant_id', 'invoice_id', 'order_id', 'amount', 'currency_id', 'status', 'refunded_amount'] as $column) {
            self::assertSame($paymentBefore->{$column}, $paymentAfter->{$column}, "payments.{$column} must be unchanged.");
        }

        // Genuine deletion listeners ran: the retained inception evidence is
        // only persisted after the SQL deletion committed (never written when
        // deletion listeners are silenced, and rolled back with a failed delete).
        $evidence = DB::table('deleted_tenant_merchant_inceptions')->where('tenant_scope_id', $originId)->first();
        self::assertNotNull($evidence, 'Tenant deletion must record central retained inception evidence.');
        self::assertSame(1, (int) $evidence->baseline_proven);
        self::assertSame(0, (int) DB::table('tenant_merchant_events')->where('tenant_id', $originId)->count());

        // ── Fresh actual customer login at tenantB ──
        $login = $this->postJson('/api/user/v1/auth/login', [
            'identity' => self::BUYER_EMAIL,
            'password' => self::BUYER_PASSWORD,
        ], ['X-Tenant-ID' => (string) $storeId]);

        $login->assertOk()
            ->assertJsonPath('data.user.id', $customerId)
            ->assertJsonPath('data.user.tenant_id', null, true);
        $token = (string) $login->json('data.token');
        self::assertNotSame('', $token, 'Login must return the existing JWT token field.');
        Auth::forgetGuards();

        // Login re-ensured the tenantB relationship idempotently — and the
        // NULL origin must never be reassigned to B.
        self::assertNull(DB::table('users')->where('id', $customerId)->value('tenant_id'));
        self::assertSame(1, (int) DB::table('tenant_customers')->where('user_id', $customerId)->count());

        // ── Owned invoice read works at tenantB ──
        $read = $this->getJson('/api/user/v1/invoices/'.$invoiceId, [
            'Authorization' => 'Bearer '.$token,
            'X-Tenant-ID' => (string) $storeId,
        ]);

        $read->assertOk()
            ->assertJsonPath('data.id', $invoiceId)
            ->assertJsonPath('data.invoice_number', 'INV-ORIGIN-DEL-0001')
            ->assertJsonPath('data.grand_total', '129.50');

        // ── Negative control: the deleted origin is no longer a valid scope
        // for the same private invoice — 404, never a leak through A. ──
        Auth::forgetGuards();
        $this->getJson('/api/user/v1/invoices/'.$invoiceId, [
            'Authorization' => 'Bearer '.$token,
            'X-Tenant-ID' => (string) $originId,
        ])->assertNotFound();

        // The read at B never reassigned the origin either.
        self::assertNull(DB::table('users')->where('id', $customerId)->value('tenant_id'));
        self::assertTrue(DB::table('tenants')->where('id', $storeId)->exists());
    }
}
