<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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
use Modules\SettlementPayout\App\Exceptions\InvalidPayoutTransitionException;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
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

    public function test_duplicate_transfer_reference_is_rejected(): void
    {
        $this->service->markProcessing($this->tenant->id, $this->payout->id, 'k1', 1, 'TenantAdmin');
        $this->service->recordPaid($this->paidData('REF-DUP'));

        // A second payout for a different settlement reusing the same reference.
        $secondPayout = $this->createApprovedPayout();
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

        return [$tenant, $vendor, $currency];
    }

    private function createApprovedPayout(): Payout
    {
        $commission = new OrderItemCommission;
        $commission->tenant_id = $this->tenant->id;
        $commission->vendor_id = $this->vendor->id;
        $commission->currency_id = $this->currency->id;
        $commission->order_id = rand(1, 1000000);
        $commission->order_item_id = rand(1, 1000000);
        $commission->gross_amount = '300.00';
        $commission->commission_base_amount = '300.00';
        $commission->commission_amount = '300.00';
        $commission->commission_type = 1;
        $commission->commission_value = '0.00';
        $commission->resolution_source = 'config_default';
        $commission->status = CommissionStatus::AVAILABLE->value;
        $commission->save();

        $generation = $this->app->make(SettlementGenerationServiceInterface::class);
        $result = $generation->generate(new SettlementGenerationData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            period: new SettlementPeriod(
                start: now()->startOfMonth()->setTimezone('UTC')->toIso8601String(),
                end: now()->endOfMonth()->setTimezone('UTC')->toIso8601String(),
                timezone: 'UTC',
            ),
        ));

        $accountId = \DB::table('vendor_payout_accounts')->insertGetId([
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenant->id,
            'provider' => 'bank',
            'external_account_reference' => 'GB29NWBK60161331926819',
            'is_verified' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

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

    private function paidData(string $reference, ?int $payoutId = null): ManualPayoutData
    {
        return new ManualPayoutData(
            tenantId: $this->tenant->id,
            payoutId: $payoutId ?? $this->payout->id,
            provider: 'bank',
            transferReference: $reference,
            transferredAt: now()->toIso8601String(),
            proofReference: null,
            note: null,
            actorId: 1,
            actorType: 'TenantAdmin',
            idempotencyKey: 'paid:'.$reference,
        );
    }
}
