<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\DTOs\ManualPayoutData;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\DuplicatePayoutReferenceException;
use Modules\SettlementPayout\App\Exceptions\IneligibleApprovalException;
use Modules\SettlementPayout\App\Exceptions\InvalidPayoutTransitionException;
use Modules\SettlementPayout\App\Exceptions\PayoutNotAvailableException;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorPayoutAccount;
use Tests\TestCase;

/**
 * Backs spec US4 / REQ-058-012..015 — lifecycle transitions, duplicate
 * transfer-reference rejection, atomic settlement paid transition, and
 * terminal non-regression.
 */
class PayoutLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private SettlementPayoutServiceInterface $service;

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    private Payout $payout;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = $this->app->make(SettlementPayoutServiceInterface::class);

        [$this->tenant, $this->vendor, $this->currency] = $this->seedRelationship();
        $this->payout = $this->createApprovedPayout();
    }

    public function test_pending_to_processing_to_paid(): void
    {
        $processing = $this->service->markProcessing($this->tenant->id, $this->payout->id, 'k1', 1, 'TenantAdmin');
        $this->assertSame(PayoutStatus::PROCESSING, $processing->status);

        $paid = $this->service->recordPaid($this->paidData('REF-001'));
        $this->assertSame(PayoutStatus::PAID, $paid->status);
        $this->assertNotNull($paid->paid_at);

        // Settlement transitioned to PAID atomically.
        $statement = $this->payout->settlement()->first();
        $this->assertSame(SettlementStatus::PAID, $statement->fresh()->status);
    }

    public function test_legacy_pending_payout_with_inconsistent_statement_cannot_start_processing(): void
    {
        \DB::table('settlements')->where('id', $this->payout->settlement_id)->update(['net_amount' => '301.00']);
        try {
            $this->service->markProcessing($this->tenant->id, $this->payout->id, 'invalid-finance', 1, 'TenantAdmin');
            self::fail('An inconsistent legacy payout requires financial review.');
        } catch (IneligibleApprovalException $error) {
            self::assertStringContainsString('need financial review', $error->getMessage());
        }
        self::assertSame(PayoutStatus::PENDING, $this->payout->fresh()->status);
    }

    public function test_processing_payout_is_revalidated_before_recording_money_as_paid(): void
    {
        $this->service->markProcessing($this->tenant->id, $this->payout->id, 'processing-valid', 1, 'TenantAdmin');
        \DB::table('settlements')->where('id', $this->payout->settlement_id)->update(['net_amount' => '301.00']);
        try {
            $this->service->recordPaid($this->paidData('INVALID-FINANCE'));
            self::fail('An inconsistent payout cannot be recorded paid.');
        } catch (IneligibleApprovalException $error) {
            self::assertStringContainsString('need financial review', $error->getMessage());
        }
        self::assertSame(PayoutStatus::PROCESSING, $this->payout->fresh()->status);
        self::assertNull($this->payout->fresh()->paid_at);
    }

    public function test_duplicate_transfer_reference_is_rejected(): void
    {
        $this->service->markProcessing($this->tenant->id, $this->payout->id, 'k1', 1, 'TenantAdmin');
        $this->service->recordPaid($this->paidData('REF-DUP'));

        // A second payout for a different settlement reusing the same reference.
        // Last month's, because this month's settlement already has a payout.
        $secondPayout = $this->createApprovedPayout(monthsAgo: 1);
        $this->service->markProcessing($this->tenant->id, $secondPayout->id, 'k2', 1, 'TenantAdmin');

        $this->expectException(DuplicatePayoutReferenceException::class);
        $this->service->recordPaid($this->paidData('REF-DUP', $secondPayout->id));
    }

    public function test_paid_is_terminal_and_cannot_regress(): void
    {
        $this->service->markProcessing($this->tenant->id, $this->payout->id, 'k1', 1, 'TenantAdmin');
        $paid = $this->service->recordPaid($this->paidData('REF-PAID'));

        $this->expectException(InvalidPayoutTransitionException::class);
        // Cancel a paid payout must be refused.
        $this->service->cancel($this->tenant->id, $paid->id, 'cancel-k', 'mistake', 1, 'TenantAdmin');
    }

    public function test_failed_can_retry_to_pending(): void
    {
        $this->service->markProcessing($this->tenant->id, $this->payout->id, 'k1', 1, 'TenantAdmin');
        $failed = $this->service->fail($this->tenant->id, $this->payout->id, 'k2', 'BANK_ERR', 'returned', 1, 'TenantAdmin');
        $this->assertSame(PayoutStatus::FAILED, $failed->status);

        $retried = $this->service->retry($this->tenant->id, $this->payout->id, 'k3', 1, 'TenantAdmin');
        $this->assertSame(PayoutStatus::PENDING, $retried->status);
    }

    public function test_hold_and_release(): void
    {
        $held = $this->service->hold($this->tenant->id, $this->payout->id, 'suspicious activity', 'hold-k', 1, 'TenantAdmin');
        $this->assertSame(PayoutStatus::HELD, $held->status);

        $released = $this->service->release($this->tenant->id, $this->payout->id, 'release-k', 1, 'TenantAdmin');
        $this->assertSame(PayoutStatus::PENDING, $released->status);
    }

    public function test_transfer_is_gated_by_frozen_local_calendar_delay(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-03T00:00:00Z'));
        DB::table('tenant_vendor_settlement_settings')->where('tenant_id', $this->tenant->id)->update([
            'payout_delay_days' => 10, 'timezone' => 'America/New_York',
        ]);
        $payout = $this->createApprovedPayout();
        // The March 1 UTC period end is February 28 19:00 local, ten calendar days
        // later crosses spring DST and is March 10 23:00 UTC.
        $available = CarbonImmutable::parse('2026-03-10T23:00:00Z');
        $this->assertTrue($available->equalTo($payout->available_at));
        DB::table('tenant_vendor_settlement_settings')->where('tenant_id', $this->tenant->id)->update(['payout_delay_days' => 0]);

        try {
            $this->service->markProcessing($this->tenant->id, $payout->id, 'too-soon', 1, 'TenantAdmin');
            $this->fail('The payout must remain pending until its frozen availability.');
        } catch (PayoutNotAvailableException) {
            $this->assertSame(PayoutStatus::PENDING, $payout->refresh()->status);
        }

        $this->travelTo($available);
        $this->service->markProcessing($this->tenant->id, $payout->id, 'on-time', 1, 'TenantAdmin');
        try {
            $this->service->recordPaid($this->paidData('REFERENCE', $payout->id, $available->subSecond()->toIso8601String()));
            $this->fail('A backdated transfer must be rejected.');
        } catch (PayoutNotAvailableException) {
            $this->assertSame(PayoutStatus::PROCESSING, $payout->refresh()->status);
        }
        $this->assertSame(PayoutStatus::PAID, $this->service->recordPaid($this->paidData('REFERENCE', $payout->id))->status);
    }

    public function test_cancelled_payout_is_recovered_once_with_append_only_evidence(): void
    {
        $this->service->cancel($this->tenant->id, $this->payout->id, 'cancel-first', 'Cancelled', 1, 'TenantAdmin');
        $url = '/api/tenant/v1/payouts/'.$this->payout->id.'/recover';
        $body = ['vendor_payout_account_id' => $this->payout->vendor_payout_account_id,
            'reason' => 'Bank confirmed no transfer', 'idempotency_key' => 'recover-first'];
        $this->postJson($url, $body)->assertUnauthorized();
        $otherTenant = Tenant::factory()->create(['is_active' => 1]);
        $this->actingAs($this->createFinanceAdmin($otherTenant), 'tenant-api')->withHeader('X-Tenant-ID', (string) $otherTenant->id);
        $this->postJson($url, $body + ['transfer_confirmed_absent' => true])->assertNotFound();
        $this->actingAs($this->createFinanceAdmin($this->tenant, 'custom'), 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->postJson($url, $body + ['transfer_confirmed_absent' => true])->assertForbidden();
        $this->actingAs($this->createFinanceAdmin($this->tenant), 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->postJson($url, $body + ['transfer_confirmed_absent' => false])->assertUnprocessable();

        $body['transfer_confirmed_absent'] = true;
        $replacementId = $this->postJson($url, $body)->assertOk()
            ->assertJsonPath('data.replaces_payout_id', $this->payout->id)->json('data.id');
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $replacementId);
        $this->postJson($url, array_replace($body, ['idempotency_key' => 'another-recovery']))->assertConflict();
        $this->postJson($url, array_replace($body, ['reason' => 'Different reason']))->assertConflict();
        $this->getJson('/api/tenant/v1/payouts/'.$this->payout->id)->assertOk()
            ->assertJsonPath('data.replacement_payout_id', $replacementId);

        $this->assertDatabaseCount('payouts', 2);
        $this->assertDatabaseHas('payout_events', ['payout_id' => $replacementId, 'event_type' => 9]);
        $this->assertSame(PayoutStatus::CANCELLED, $this->payout->refresh()->status);
        $this->service->markProcessing($this->tenant->id, $replacementId, 'send-replacement', 1, 'TenantAdmin');
        $this->service->recordPaid($this->paidData('RECOVERED-TRANSFER', $replacementId));
        $this->assertSame(SettlementStatus::PAID, $this->payout->settlement()->first()->status);
        $this->assertSame(PayoutStatus::CANCELLED, $this->payout->refresh()->status);
    }

    public function test_database_allows_only_one_live_payout_for_a_settlement(): void
    {
        $this->expectException(QueryException::class);
        Payout::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'settlement_id' => $this->payout->settlement_id,
            'attempt_number' => 2,
            'currency_id' => $this->currency->id,
            'status' => PayoutStatus::PENDING,
        ]);
    }

    private function createFinanceAdmin(Tenant $tenant, string $permissionType = 'all'): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => $permissionType]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'is_active' => 1]);
    }

    // --- Helpers -------------------------------------------------------

    private function seedRelationship(): array
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $currency = Currency::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => 2,
            'commission_percentage' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Approval also requires an enabled settlement setting for the pair:
        // without it `assertApprovalEligible()` refuses, and the fixture had
        // only the `tenant_vendors` row.
        \DB::table('tenant_vendor_settlement_settings')->insert([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'currency_id' => $currency->id,
            'cadence' => 1,
            'timezone' => 'UTC',
            'payout_delay_days' => 0,
            'minimum_payout_amount' => '0.00',
            'is_enabled' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenant, $vendor, $currency];
    }

    /**
     * @param  int  $monthsAgo  Which month to settle. Generation is idempotent
     *                          per (tenant, vendor, currency, period), so a
     *                          second payout needs a second period — with the
     *                          same one it returns the first payout, which is
     *                          the behaviour the idempotency case relies on.
     */
    private function createApprovedPayout(int $monthsAgo = 0): Payout
    {
        $month = now()->subMonthsNoOverflow($monthsAgo + 1);

        $commission = new OrderItemCommission;
        $commission->tenant_id = $this->tenant->id;
        $commission->vendor_id = $this->vendor->id;
        $commission->currency_id = $this->currency->id;
        $commission->order_id = rand(1, 1000000);
        $commission->order_item_id = rand(1, 1000000);
        $commission->gross_amount = '600.00';
        $commission->commission_base_amount = '600.00';
        $commission->commission_amount = '300.00';
        // `commission_type` casts to `CommissionRuleType`, a **string**
        // enum ('percentage' / 'fixed'); the literal 1 this fixture used
        // threw `"1" is not a valid backing value` before any assertion ran.
        $commission->commission_type = CommissionRuleType::PERCENTAGE->value;
        $commission->commission_value = '50.00';
        $commission->resolution_source = 'config_default';
        $commission->status = CommissionStatus::AVAILABLE->value;
        $commission->save();

        // Sources are bounded by `created_at` between the period's start and
        // end (OrderItemCommissionRepository::forSettlement), so a commission
        // left at `now()` gives an earlier period nothing to settle and
        // generation produces no settlement at all.
        $commission->forceFill(['created_at' => $month->copy()->startOfMonth()->addDay()])->save();

        $generation = $this->app->make(SettlementGenerationServiceInterface::class);
        $result = $generation->generate(new SettlementGenerationData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            period: new SettlementPeriod(
                start: $month->copy()->startOfMonth()->setTimezone('UTC')->toIso8601String(),
                end: $month->copy()->startOfMonth()->addMonth()->setTimezone('UTC')->toIso8601String(),
                timezone: 'UTC',
            ),
        ));

        // `external_account_reference` is an `encrypted` cast (SEC-001), so a
        // row inserted through the query builder stores plaintext and every
        // read of it throws `DecryptException`. Written through the model so
        // the cast applies.
        // One account per (vendor, tenant) — the pair is unique, and this
        // helper runs twice in the duplicate-reference test.
        $accountId = VendorPayoutAccount::updateOrCreate(
            ['vendor_id' => $this->vendor->id, 'tenant_id' => $this->tenant->id],
            [
                'provider' => 'bank',
                'external_account_reference' => 'GB29NWBK60161331926819',
                'is_verified' => 1,
            ],
        )->id;

        $service = $this->app->make(SettlementPayoutServiceInterface::class);

        return $service->approve(new SettlementApprovalData(
            tenantId: $this->tenant->id,
            settlementId: $result->settlement->id,
            vendorPayoutAccountId: $accountId,
            actorId: 1,
            actorType: 'TenantAdmin',
            note: null,
            idempotencyKey: 'approve:'.$result->settlement->id.':'.uniqid(),
        ));
    }

    private function paidData(string $reference, ?int $payoutId = null, ?string $transferredAt = null): ManualPayoutData
    {
        return new ManualPayoutData(
            tenantId: $this->tenant->id,
            payoutId: $payoutId ?? $this->payout->id,
            provider: 'bank',
            transferReference: $reference,
            transferredAt: $transferredAt ?? now()->toIso8601String(),
            proofReference: null,
            note: null,
            actorId: 1,
            actorType: 'TenantAdmin',
            idempotencyKey: 'paid:'.$reference,
        );
    }
}
