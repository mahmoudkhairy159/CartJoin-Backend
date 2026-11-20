<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\IneligibleApprovalException;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorPayoutAccount;
use Tests\TestCase;

/**
 * Backs spec US3 / REQ-058-009..011 — approval eligibility, masked immutable
 * destination snapshot, and one-payout-per-settlement idempotency.
 */
class SettlementApprovalTest extends TestCase
{
    use RefreshDatabase;

    private SettlementPayoutServiceInterface $service;

    private SettlementGenerationServiceInterface $generation;

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    private int $accountId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-19T12:00:00Z'));
        $this->service = $this->app->make(SettlementPayoutServiceInterface::class);
        $this->generation = $this->app->make(SettlementGenerationServiceInterface::class);

        [$this->tenant, $this->vendor, $this->currency] = $this->seedRelationship();
        $this->accountId = $this->seedPayoutAccount();
    }

    public function test_approve_creates_one_payout_with_masked_destination(): void
    {
        $this->seedCommission('200.00');
        $statement = $this->generateClosed();

        $payout = $this->service->approve($this->approvalData($statement->id));

        $this->assertSame(PayoutStatus::PENDING, $payout->status);
        $this->assertSame('200.00', (string) $payout->amount);
        $this->assertSame($this->currency->id, $payout->currency_id);
        $this->assertNotEmpty($payout->destination_snapshot['reference']);
        $this->assertStringContainsString('*', $payout->destination_snapshot['reference']);
        $this->assertSame(
            VendorPayoutAccount::findOrFail($this->accountId)->verification_version,
            $payout->destination_verification_version,
        );
        $statement->refresh();
        $this->assertSame(SettlementStatus::PAYOUT_PENDING, $statement->status);
    }

    public function test_repeat_approval_is_idempotent(): void
    {
        $this->seedCommission('100.00');
        $statement = $this->generateClosed();
        $data = $this->approvalData($statement->id);

        $first = $this->service->approve($data);
        $second = $this->service->approve($data);

        $this->assertSame($first->id, $second->id);
        $this->assertCount(1, Payout::where('settlement_id', $statement->id)->get());
    }

    public function test_approve_rejects_non_positive_amount(): void
    {
        // Zero-activity scheduled close -> zero net amount -> ineligible.
        $statement = $this->generateClosedZero();

        $this->expectException(IneligibleApprovalException::class);
        $this->service->approve($this->approvalData($statement->id));
    }

    public function test_approve_rejects_unverified_account(): void
    {
        $this->seedCommission('100.00');
        $statement = $this->generateClosed();

        $unverifiedId = $this->seedPayoutAccount(verified: false);

        $this->expectException(IneligibleApprovalException::class);
        $this->service->approve($this->approvalData($statement->id, $unverifiedId));
    }

    public function test_legacy_positive_commission_credit_cannot_be_approved_even_with_a_valid_checksum(): void
    {
        $this->seedCommission('100.00');
        $statement = $this->generateClosed();
        // Reproduce the old source bug without rewriting any real statement:
        // only a positive platform fee survives as the supposed vendor balance.
        \DB::table('settlement_lines')->where('settlement_id', $statement->id)->where('line_type', 1)->delete();
        \DB::table('settlement_lines')->where('settlement_id', $statement->id)->update(['amount' => '100.00']);
        $payload = $statement->lines()->get()->map(fn ($line) => ['source_event_key' => $line->source_event_key,
            'line_type' => $line->line_type->value, 'amount' => (string) $line->amount])->all();
        \DB::table('settlements')->where('id', $statement->id)->update(['net_amount' => '100.00',
            'gross_amount' => '100.00', 'calculation_hash' => SourceEventKeyBuilder::calculationHash($payload)]);

        $this->expectException(IneligibleApprovalException::class);
        $this->expectExceptionMessage('need financial review');
        $this->service->approve($this->approvalData($statement->id));
    }

    public function test_valid_line_hash_does_not_allow_a_different_header_net_to_be_paid(): void
    {
        $this->seedCommission('100.00');
        $statement = $this->generateClosed();
        \DB::table('settlements')->where('id', $statement->id)->update(['net_amount' => '110.00']);
        $this->expectException(IneligibleApprovalException::class);
        $this->expectExceptionMessage('need financial review');
        $this->service->approve($this->approvalData($statement->id));
    }

    public function test_approval_rejects_a_source_reference_that_differs_from_the_retained_manifest(): void
    {
        $this->seedCommission('100.00');
        $statement = $this->generateClosed();
        $sale = $statement->lines()->where('source_type', 'sale')->firstOrFail();
        // Source identity is independently verified even though the legacy
        // calculation hash only covers key, line type and amount.
        \DB::table('settlement_lines')->where('id', $sale->id)->update(['source_id' => $sale->source_id + 1]);

        $this->expectException(IneligibleApprovalException::class);
        $this->expectExceptionMessage('need financial review');
        $this->service->approve($this->approvalData($statement->id));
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

    private function seedPayoutAccount(bool $verified = true): int
    {
        // `external_account_reference` is an `encrypted` cast (SEC-001): a row
        // inserted through the query builder stores plaintext, and every read
        // throws `DecryptException`. The pair is also unique, so repeat calls
        // update the one account rather than inserting a second.
        $account = VendorPayoutAccount::firstOrCreate(
            ['vendor_id' => $this->vendor->id, 'tenant_id' => $this->tenant->id],
            [
                'provider' => 'bank',
                'external_account_reference' => 'GB29NWBK60161331926819',
            ],
        )->refresh();
        $accounts = $this->app->make(VendorPayoutAccountServiceInterface::class);
        if ($verified) {
            $accounts->verify((int) $account->id, $account->destination_revision, 'fixture-owner-review', 1);
        } else {
            $accounts->unverify((int) $account->id);
        }

        return (int) $account->id;
    }

    private function seedCommission(string $amount): OrderItemCommission
    {
        $commission = new OrderItemCommission;
        $commission->tenant_id = $this->tenant->id;
        $commission->vendor_id = $this->vendor->id;
        $commission->currency_id = $this->currency->id;
        $commission->order_id = rand(1, 1000000);
        $commission->order_item_id = rand(1, 1000000);
        // Amount is the vendor's net from a valid 50% commission snapshot.
        $commission->gross_amount = bcmul($amount, '2', 2);
        $commission->commission_base_amount = bcmul($amount, '2', 2);
        $commission->commission_amount = $amount;
        // `commission_type` casts to `CommissionRuleType`, a **string**
        // enum ('percentage' / 'fixed'); the literal 1 this fixture used
        // threw `"1" is not a valid backing value` before any assertion ran.
        $commission->commission_type = CommissionRuleType::PERCENTAGE->value;
        $commission->commission_value = '50.00';
        $commission->resolution_source = 'config_default';
        $commission->status = CommissionStatus::AVAILABLE->value;
        $commission->created_at = now()->subSeconds(5);
        $commission->save();

        return $commission;
    }

    private function generateClosed(): Settlement
    {
        $result = $this->generation->generate(new SettlementGenerationData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            period: $this->period(),
        ));

        return $result->settlement;
    }

    private function generateClosedZero(): Settlement
    {
        $result = $this->generation->generate(new SettlementGenerationData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            period: $this->period(),
            scheduled: true,
        ));

        return $result->settlement;
    }

    private function period(): SettlementPeriod
    {
        return new SettlementPeriod(
            start: now()->startOfMonth()->setTimezone('UTC')->toIso8601String(),
            end: now()->setTimezone('UTC')->toIso8601String(),
            timezone: 'UTC',
        );
    }

    private function approvalData(int $settlementId, ?int $accountId = null): SettlementApprovalData
    {
        return new SettlementApprovalData(
            tenantId: $this->tenant->id,
            settlementId: $settlementId,
            vendorPayoutAccountId: $accountId ?? $this->accountId,
            actorId: 1,
            actorType: 'TenantAdmin',
            note: 'ok',
            idempotencyKey: 'approve:'.$settlementId.':test',
        );
    }
}
