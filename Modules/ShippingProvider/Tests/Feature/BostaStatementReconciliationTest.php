<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CodCollectionEvidenceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Contracts\BostaStatementServiceInterface;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Enums\BostaStatementReviewReason;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\BostaRemittanceLine;
use Modules\ShippingProvider\App\Models\BostaStatementAllocation;
use Modules\ShippingProvider\App\Models\BostaStatementEntry;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class BostaStatementReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/tenant/v1/shipping-providers/bosta/statements';

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.enabled' => true, 'shippingprovider.bosta.enabled' => false]);
        Http::preventStrayRequests();
    }

    public function test_preview_and_import_require_permission_and_hide_foreign_bindings(): void
    {
        $tenant = Tenant::factory()->create();
        $foreign = Tenant::factory()->create();
        $binding = $this->binding($foreign);
        $fixture = $this->statement($binding);

        $this->postJson(self::ENDPOINT.'/preview', $fixture)->assertUnauthorized();
        $this->actingAs(TenantAdmin::factory()->forTenant($tenant->id)->create(), 'tenant-api');
        $this->postJson(self::ENDPOINT, $fixture)->assertForbidden();

        $this->actingAs($this->staff($tenant), 'tenant-api');
        $this->postJson(self::ENDPOINT.'/preview', $fixture)->assertNotFound();
        $this->postJson(self::ENDPOINT, $fixture)->assertNotFound();
        $this->assertDatabaseCount('bosta_statement_batches', 0);
        Http::assertNothingSent();
    }

    public function test_read_only_preview_and_typed_import_enforce_exact_cumulative_balance_and_preserve_finance_records(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->staff($tenant);
        $binding = $this->binding($tenant);
        [$booking, $order, $payment] = $this->fulfillment($binding, $staff);
        $statement = $this->statement($binding);
        $paymentBefore = $payment->fresh()->getRawOriginal();
        $orderBefore = $order->fresh()->getRawOriginal();
        $payoutCount = DB::table('payouts')->count();

        $preview = $this->actingAs($staff, 'tenant-api')->postJson(self::ENDPOINT.'/preview', $statement)->assertOk()
            ->assertJsonPath('data.batch_id', null)
            ->assertJsonPath('data.rows.0.payment_id', $payment->id)
            ->assertJsonPath('data.rows.0.disposition', 'matched')
            ->assertJsonPath('data.reviews.0.reason', 'transfer_short')
            ->assertJsonPath('data.reviews.0.expected_amount', '46.50')
            ->assertJsonPath('data.reviews.0.transfer_amount', '40.20')
            ->assertJsonPath('data.reviews.0.variance_amount', '-6.30');
        foreach (['batches', 'entries', 'batch_entries', 'allocations', 'reviews'] as $table) {
            $this->assertDatabaseCount('bosta_statement_'.$table, 0);
        }

        $import = $this->postJson(self::ENDPOINT, $statement)->assertOk();
        self::assertSame($preview->json('data.rows'), $import->json('data.rows'));
        self::assertSame($preview->json('data.reviews'), $import->json('data.reviews'));
        $this->assertDatabaseCount('bosta_statement_entries', 4);
        $this->assertDatabaseCount('bosta_statement_allocations', 4);
        $reviews = app(BostaStatementServiceInterface::class);
        self::assertSame(1, $reviews->paginateAttention($tenant->id, 15, 1)->total());

        $supplement = $statement;
        $supplement['statement_reference'] = 'SYNTHETIC-SUPPLEMENT';
        $extra = [...$statement['rows'][1], 'line_reference' => '05-TRANSFER', 'amount' => '6.30'];
        $supplement['rows'] = [$extra, $statement['rows'][1]];
        $this->postJson(self::ENDPOINT, $supplement)->assertOk()
            ->assertJsonPath('data.rows.0.disposition', 'replayed')->assertJsonCount(0, 'data.reviews');
        $this->assertDatabaseCount('bosta_statement_batch_entries', 6);
        $this->assertDatabaseCount('bosta_statement_allocations', 5);
        $this->assertDatabaseCount('bosta_statement_reviews', 2);
        self::assertSame(0, $reviews->paginateAttention($tenant->id, 15, 1)->total());

        $overage = [...$statement, 'statement_reference' => 'SYNTHETIC-OVERAGE',
            'rows' => [[...$extra, 'line_reference' => '06-TRANSFER', 'amount' => '0.01']]];
        $this->postJson(self::ENDPOINT, $overage)->assertOk()
            ->assertJsonPath('data.reviews.0.reason', 'transfer_overage')
            ->assertJsonPath('data.reviews.0.variance_amount', '0.01');
        self::assertSame(BostaStatementReviewReason::TRANSFER_OVERAGE->value,
            $reviews->paginateAttention($tenant->id, 15, 1)->items()[0]->reason);
        $this->assertDatabaseHas('bosta_statement_reviews', [
            'booking_id' => $booking->id, 'reason' => BostaStatementReviewReason::TRANSFER_SHORT->value,
        ]);
        self::assertSame($paymentBefore, $payment->fresh()->getRawOriginal());
        self::assertSame($orderBefore, $order->fresh()->getRawOriginal());
        $this->assertDatabaseCount('payouts', $payoutCount);
        $this->postJson('/api/tenant/v1/shipping-providers/bosta/remittances', [
            'binding_id' => $binding->id,
            'rows' => [['tracking_number' => $booking->tracking_number, 'transfer_reference' => 'LATE-LEGACY',
                'collected_amount' => '50.50', 'fee_amount' => '2.30', 'net_amount' => '48.20', 'transferred_at' => '2025-02-11']],
        ])->assertOk()->assertJsonPath('data.0.review_reason', 'already_remitted');
        Http::assertNothingSent();
    }

    public function test_replays_preserve_receipt_and_any_changed_source_is_rejected_atomically(): void
    {
        $tenant = Tenant::factory()->create();
        $binding = $this->binding($tenant);
        $this->actingAs($this->staff($tenant), 'tenant-api');
        $statement = $this->statement($binding);
        $source = $this->postJson(self::ENDPOINT, $statement)->assertOk()
            ->assertJsonPath('data.rows.0.reason', 'booking_not_found')
            ->assertJsonCount(4, 'data.reviews');

        $statement['rows'] = array_reverse($statement['rows']);
        $this->postJson(self::ENDPOINT, $statement)->assertOk()
            ->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.rows.0.disposition', 'replayed')
            ->assertJsonPath('data.batch_id', $source->json('data.batch_id'))
            ->assertJsonPath('data.reviews', $source->json('data.reviews'));
        $this->assertDatabaseCount('bosta_statement_batches', 1);
        $this->assertDatabaseCount('bosta_statement_entries', 4);
        $this->assertDatabaseCount('bosta_statement_reviews', 4);

        $statement['rows'][0]['amount'] = '-1.69';
        $this->postJson(self::ENDPOINT.'/preview', $statement)->assertConflict();
        $statement['statement_reference'] = 'STMT-CONFLICT';
        $statement['rows'][] = [...$statement['rows'][0], 'line_reference' => '00-NEW'];
        $this->postJson(self::ENDPOINT, $statement)->assertConflict();
        $this->assertDatabaseCount('bosta_statement_batches', 1);
        $this->assertDatabaseCount('bosta_statement_entries', 4);
        Http::assertNothingSent();
    }

    public function test_recheck_uses_new_evidence_without_changing_the_original_receipt_or_duplicating_allocations(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->staff($tenant);
        $binding = $this->binding($tenant);
        [$booking, $order, $payment] = $this->fulfillment($binding, $staff, approved: false, observed: false);
        $statement = $this->statement($binding);
        $statement['rows'][] = [...$statement['rows'][0], 'line_reference' => '05-WRONG-COLLECTION', 'amount' => '50.51'];
        $receipt = $this->actingAs($staff, 'tenant-api')->postJson(self::ENDPOINT, $statement)->assertOk()
            ->assertJsonPath('data.recheck_available', true)
            ->assertJsonPath('data.rows.0.reason', 'collection_unverified');
        $batchId = $receipt->json('data.batch_id');
        $url = self::ENDPOINT.'/'.$batchId.'/recheck';
        $entries = DB::table('bosta_statement_entries')->orderBy('id')->get()->toArray();

        $denied = TenantAdmin::factory()->forTenant($tenant->id)->create();
        $this->actingAs($denied, 'tenant-api')->postJson($url)->assertForbidden();
        $this->actingAs($this->staff(Tenant::factory()->create()), 'tenant-api')->postJson($url)->assertNotFound();
        $this->actingAs($staff, 'tenant-api')->postJson($url)->assertOk()->assertJsonPath('data.recheck_available', true);
        $this->assertDatabaseCount('bosta_statement_reviews', 5);
        $this->assertDatabaseCount('bosta_statement_allocations', 0);

        $this->observe($booking);
        $this->postJson($url)->assertOk()->assertJsonPath('data.rows.0.reason', 'approval_missing')
            ->assertJsonPath('data.recheck_available', true);
        $this->assertDatabaseCount('bosta_statement_reviews', 10);
        $this->assertDatabaseCount('bosta_statement_allocations', 0);
        self::assertNull($payment->fresh()->paid_at);
        $attention = app(BostaStatementServiceInterface::class);
        self::assertSame(5, $attention->paginateAttention($tenant->id, 15, 1)->total());
        self::assertSame(BostaStatementReviewReason::APPROVAL_MISSING->value,
            $attention->paginateAttention($tenant->id, 15, 1)->items()[0]->reason);

        $payment->update(['status' => PaymentStatus::PAID, 'paid_at' => '2025-02-10 12:00:00',
            'confirmed_by_type' => TenantAdmin::class, 'confirmed_by_id' => $staff->id]);
        $paymentBefore = $payment->fresh()->getRawOriginal();
        $orderBefore = $order->fresh()->getRawOriginal();
        $this->postJson($url)->assertOk()->assertJsonPath('data.batch_id', $batchId)
            ->assertJsonPath('data.rows.0.disposition', 'matched')
            ->assertJsonPath('data.rows.4.reason', 'charge_mismatch')
            ->assertJsonPath('data.reviews.1.variance_amount', '-6.30')
            ->assertJsonPath('data.recheck_available', false);
        self::assertSame(2, $attention->paginateAttention($tenant->id, 15, 1)->total());
        $this->assertDatabaseHas('bosta_statement_reviews', ['batch_id' => $batchId, 'rechecked_by_id' => $staff->id, 'reason' => null]);
        $this->assertDatabaseCount('bosta_statement_allocations', 4);
        $this->assertDatabaseCount('bosta_statement_reviews', 16);

        $this->postJson($url)->assertOk()->assertJsonPath('data.rows.0.disposition', 'replayed')
            ->assertJsonPath('data.reviews.1.variance_amount', '-6.30');
        $this->postJson(self::ENDPOINT, $statement)->assertOk()->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.recheck_available', false)
            ->assertJsonPath('data.rows.0.reason', 'collection_unverified')
            ->assertJsonPath('data.reviews', $receipt->json('data.reviews'));
        $this->assertDatabaseCount('bosta_statement_batches', 1);
        $this->assertDatabaseCount('bosta_statement_allocations', 4);
        $this->assertDatabaseCount('bosta_statement_reviews', 16);
        self::assertEquals($entries, DB::table('bosta_statement_entries')->orderBy('id')->get()->toArray());
        self::assertSame($paymentBefore, $payment->fresh()->getRawOriginal());
        self::assertSame($orderBefore, $order->fresh()->getRawOriginal());
        $this->assertDatabaseCount('payouts', 0);
        Http::assertNothingSent();
    }

    public function test_import_rejects_invalid_amounts_versions_and_duplicate_source_ids(): void
    {
        $tenant = Tenant::factory()->create();
        $binding = $this->binding($tenant);
        $this->actingAs($this->staff($tenant), 'tenant-api');
        $statement = $this->statement($binding);

        foreach ([50.5, '1e2', '0.000', '-0.50', '0.00'] as $amount) {
            $invalid = $statement;
            $invalid['rows'][0]['amount'] = $amount;
            $this->postJson(self::ENDPOINT, $invalid)->assertUnprocessable()->assertJsonValidationErrors('rows.0.amount');
        }

        $invalid = [...$statement, 'version' => 1, 'tenant_id' => 99];
        $invalid['rows'][] = $statement['rows'][0];
        $this->postJson(self::ENDPOINT, $invalid)->assertUnprocessable()
            ->assertJsonValidationErrors(['version', 'tenant_id', 'rows.0.line_reference', 'rows.4.line_reference']);
        $this->assertDatabaseCount('bosta_statement_entries', 0);
        Http::assertNothingSent();
    }

    public function test_multi_parcel_fulfillment_requires_review(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->staff($tenant);
        $binding = $this->binding($tenant);
        [, $order] = $this->fulfillment($binding, $staff);
        Shipment::create(['tenant_id' => $tenant->id, 'order_id' => $order->id, 'status' => ShipmentStatus::DELIVERED]);

        $this->actingAs($staff, 'tenant-api')->postJson(self::ENDPOINT, $this->statement($binding))->assertOk()
            ->assertJsonPath('data.rows.0.reason', 'charge_mismatch')->assertJsonCount(4, 'data.reviews');
        $this->assertDatabaseCount('bosta_statement_allocations', 0);
        Http::assertNothingSent();
    }

    public function test_statement_source_entries_are_append_only(): void
    {
        $tenant = Tenant::factory()->create();
        $binding = $this->binding($tenant);
        $this->actingAs($this->staff($tenant), 'tenant-api')->postJson(self::ENDPOINT, $this->statement($binding))->assertOk();

        $entry = BostaStatementEntry::where('tenant_id', $tenant->id)->firstOrFail();
        $this->expectException(\LogicException::class);
        $entry->update(['amount' => '1.00']);
    }

    public function test_v2_does_not_allocate_an_existing_legacy_match_or_an_unapproved_payment(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->staff($tenant);
        $binding = $this->binding($tenant);
        [$booking, $order, $payment] = $this->fulfillment($binding, $staff);
        $this->actingAs($staff, 'tenant-api')->postJson('/api/tenant/v1/shipping-providers/bosta/remittances', [
            'binding_id' => $binding->id,
            'rows' => [['tracking_number' => $booking->tracking_number, 'transfer_reference' => 'LEGACY-STMT',
                'collected_amount' => '50.50', 'fee_amount' => '2.30', 'net_amount' => '48.20', 'transferred_at' => '2025-02-11']],
        ])->assertOk()->assertJsonPath('data.0.status', 'matched');

        $this->postJson(self::ENDPOINT, $this->statement($binding))->assertOk()
            ->assertJsonPath('data.rows.0.reason', 'already_remitted');
        $this->assertDatabaseHas('bosta_remittance_lines', ['matched_booking_id' => $booking->id, 'payment_id' => $payment->id, 'order_id' => $order->id]);
        $this->assertDatabaseCount('bosta_statement_allocations', 0);

        [, , $unapproved] = $this->fulfillment($binding, $staff, 'UNAPPROVED', approved: false);
        $statement = $this->statement($binding, 'UNAPPROVED');
        $this->postJson(self::ENDPOINT, $statement)->assertOk()
            ->assertJsonPath('data.rows.0.reason', 'approval_missing');
        $this->assertDatabaseHas('payments', ['id' => $unapproved->id, 'paid_at' => null, 'confirmed_by_id' => null]);
        $this->assertDatabaseCount('bosta_statement_allocations', 0);
        Http::assertNothingSent();
    }

    public function test_legacy_match_requires_the_order_seller_and_corroborated_collection(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->staff($tenant);
        $binding = $this->binding($tenant);
        [$mismatch] = $this->fulfillment($binding, $staff, 'WRONG-SELLER');
        Shipment::findOrFail($mismatch->shipment_id)->forceFill(['vendor_id' => Vendor::factory()->create()->id])->save();
        [$unverified] = $this->fulfillment($binding, $staff, 'UNVERIFIED');
        DB::table('bosta_booking_observations')->where('bosta_booking_id', $unverified->id)->update(['corroborated' => 0]);
        $this->actingAs($staff, 'tenant-api')->postJson('/api/tenant/v1/shipping-providers/bosta/remittances', [
            'binding_id' => $binding->id,
            'rows' => array_map(fn (string $tracking) => [
                'tracking_number' => $tracking, 'transfer_reference' => 'LEGACY-'.$tracking,
                'collected_amount' => '50.50', 'fee_amount' => '2.30', 'net_amount' => '48.20', 'transferred_at' => '2025-02-11',
            ], ['WRONG-SELLER', 'UNVERIFIED']),
        ])->assertOk()->assertJsonPath('data.0.review_reason', 'booking_not_found')
            ->assertJsonPath('data.0.order_id', null)->assertJsonPath('data.1.review_reason', 'collection_unverified');
        $this->assertDatabaseCount('bosta_remittance_lines', 2);
        self::assertFalse(BostaRemittanceLine::whereNotNull('matched_booking_id')->exists());
    }

    public function test_cash_capture_checks_the_latest_delivery_even_if_an_older_one_was_verified(): void
    {
        $tenant = Tenant::factory()->create();
        [$booking, $order] = $this->fulfillment($this->binding($tenant), $this->staff($tenant));
        $evidence = app(CodCollectionEvidenceInterface::class);
        $evidence->assertForCodCapture($tenant->id, $order->currency_id, [$order->id => '50.50']);
        DB::table('bosta_booking_observations')->insert([
            'tenant_id' => $tenant->id, 'bosta_booking_id' => $booking->id, 'event_key' => hash('sha256', 'later'),
            'carrier_state' => 45, 'corroborated' => 0, 'cod_collected' => '50.50', 'occurred_at' => '2025-02-09 23:00:00',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $evidence->assertForCodCapture($tenant->id, $order->currency_id, [$order->id => '50.50']);
    }

    public function test_cash_capture_rejects_a_shipment_from_another_seller_on_the_same_store(): void
    {
        $tenant = Tenant::factory()->create();
        [$booking, $order] = $this->fulfillment($this->binding($tenant), $this->staff($tenant));
        Shipment::findOrFail($booking->shipment_id)->forceFill(['vendor_id' => Vendor::factory()->create()->id])->save();

        $this->expectException(\InvalidArgumentException::class);
        app(CodCollectionEvidenceInterface::class)->assertForCodCapture($tenant->id, $order->currency_id, [$order->id => '50.50']);
    }

    public function test_voided_shipment_cannot_confirm_a_remittance_or_cash_capture(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->staff($tenant);
        $binding = $this->binding($tenant);
        [$booking, $order] = $this->fulfillment($binding, $staff);
        Shipment::findOrFail($booking->shipment_id)->forceFill(['voided_at' => now(), 'voided_reason' => 'Test void'])->save();
        $this->actingAs($staff, 'tenant-api')->postJson('/api/tenant/v1/shipping-providers/bosta/remittances', [
            'binding_id' => $binding->id,
            'rows' => [['tracking_number' => $booking->tracking_number, 'transfer_reference' => 'VOIDED',
                'collected_amount' => '50.50', 'fee_amount' => '2.30', 'net_amount' => '48.20', 'transferred_at' => '2025-02-11']],
        ])->assertOk()->assertJsonPath('data.0.review_reason', 'booking_not_found')
            ->assertJsonPath('data.0.order_id', null);

        $this->expectException(\InvalidArgumentException::class);
        app(CodCollectionEvidenceInterface::class)->assertForCodCapture($tenant->id, $order->currency_id, [$order->id => '50.50']);
    }

    public function test_a_vetoed_statement_allocation_rolls_back_the_entire_receipt(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->staff($tenant);
        $binding = $this->binding($tenant);
        $this->fulfillment($binding, $staff);
        BostaStatementAllocation::saving(static fn (): bool => false);
        $this->actingAs($staff, 'tenant-api')->postJson(self::ENDPOINT, $this->statement($binding))->assertServerError();
        $this->assertDatabaseCount('bosta_statement_batches', 0);
        $this->assertDatabaseCount('bosta_statement_entries', 0);
        $this->assertDatabaseCount('bosta_statement_allocations', 0);
    }

    public function test_a_vetoed_remittance_write_rolls_back_the_whole_import(): void
    {
        $tenant = Tenant::factory()->create();
        $staff = $this->staff($tenant);
        $binding = $this->binding($tenant);
        [$booking] = $this->fulfillment($binding, $staff);
        BostaRemittanceLine::saving(fn (BostaRemittanceLine $line) => $line->tracking_number !== 'VETO');
        $this->actingAs($staff, 'tenant-api')->postJson('/api/tenant/v1/shipping-providers/bosta/remittances', [
            'binding_id' => $binding->id,
            'rows' => array_map(fn (string $tracking) => [
                'tracking_number' => $tracking, 'transfer_reference' => 'LEGACY-'.$tracking,
                'collected_amount' => '50.50', 'fee_amount' => '2.30', 'net_amount' => '48.20', 'transferred_at' => '2025-02-11',
            ], [$booking->tracking_number, 'VETO']),
        ])->assertServerError();
        $this->assertDatabaseCount('bosta_remittance_lines', 0);
    }

    private function staff(Tenant $tenant): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['shipping-providers.reconcile-cod'],
        ]);

        return TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
    }

    private function binding(Tenant $tenant): TenantShippingProvider
    {
        $provider = ShippingProvider::firstOrCreate(['code' => 'bosta'], ['name' => 'Bosta evidence fixture', 'status' => 1]);

        return TenantShippingProvider::create(['tenant_id' => $tenant->id, 'provider_id' => $provider->id, 'is_active' => 0]);
    }

    private function statement(TenantShippingProvider $binding, string $alternateTracking = ''): array
    {
        $csv = file(dirname(__DIR__).'/Fixtures/bosta-cod-statement-v2.csv', FILE_IGNORE_NEW_LINES);
        $columns = str_getcsv(array_shift($csv), escape: '');
        $rows = array_map(fn (string $line): array => array_combine($columns, str_getcsv($line, escape: '')), $csv);
        $envelope = array_intersect_key($rows[0], array_flip(['version', 'binding_id', 'statement_reference']));
        $envelope['version'] = (int) $envelope['version'];
        $envelope['binding_id'] = $binding->id;
        $envelope['rows'] = array_map(fn (array $row): array => array_diff_key($row, $envelope), $rows);
        if ($alternateTracking !== '') {
            $envelope['statement_reference'] .= '-'.$alternateTracking;
            foreach ($envelope['rows'] as &$row) {
                $row['line_reference'] .= '-'.$alternateTracking;
                $row['tracking_number'] = $alternateTracking;
            }
        }

        return $envelope;
    }

    private function fulfillment(TenantShippingProvider $binding, TenantAdmin $staff, string $tracking = 'TRACK-FIXTURE', bool $approved = true, bool $observed = true): array
    {
        $currency = Currency::where('code', 'EGP')->first() ?? Currency::factory()->create(['code' => 'EGP']);
        $buyer = User::factory()->create(['tenant_id' => $binding->tenant_id]);
        $order = Order::factory()->create([
            'tenant_id' => $binding->tenant_id, 'user_id' => $buyer->id,
            'currency_id' => $currency->id, 'grand_total' => '50.50',
        ]);
        $shipment = Shipment::create(['tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'status' => ShipmentStatus::DELIVERED]);
        $booking = BostaBooking::create([
            'tenant_id' => $order->tenant_id, 'shipment_id' => $shipment->id, 'provider_id' => $binding->provider_id,
            'binding_id' => $binding->id, 'actor_id' => $staff->id, 'reference' => (string) Str::uuid(),
            'district_id' => 'fixture-district', 'parcel_size' => 'SMALL', 'seal_fingerprint' => str_repeat('a', 64),
            'cod_due' => '50.50', 'status' => BostaBookingStatus::BOOKED, 'is_test' => false,
            'delivery_id' => 'DELIVERY-'.$tracking, 'tracking_number' => $tracking,
        ]);
        if ($observed) {
            $this->observe($booking);
        }
        $payment = Payment::create([
            'tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'provider' => PaymentGatewayProvider::COD,
            'amount' => '50.50', 'currency_id' => $currency->id,
            'status' => $approved ? PaymentStatus::PAID : PaymentStatus::AWAITING_CONFIRMATION,
            'paid_at' => $approved ? '2025-02-10 12:00:00' : null,
            'confirmed_by_id' => $approved ? $staff->id : null, 'confirmed_by_type' => $approved ? TenantAdmin::class : null,
        ]);

        return [$booking, $order, $payment];
    }

    private function observe(BostaBooking $booking): void
    {
        DB::table('bosta_booking_observations')->insert([
            'tenant_id' => $booking->tenant_id, 'bosta_booking_id' => $booking->id, 'event_key' => hash('sha256', $booking->tracking_number),
            'carrier_state' => 45, 'corroborated' => 1, 'cod_collected' => '50.50', 'occurred_at' => '2025-02-09 22:30:00',
        ]);
    }
}
