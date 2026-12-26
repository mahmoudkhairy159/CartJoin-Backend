<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Backs spec US5 / acceptance scenario 9 — a vendor's tenant-A workspace
 * must not surface tenant-B statements/payouts, and a cross-vendor id must
 * 404. Wrong-scope returns 404, not 403.
 */
class VendorIsolationTest extends TestCase
{
    use RefreshDatabase;

    private SettlementPayoutServiceInterface $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = $this->app->make(SettlementPayoutServiceInterface::class);
    }

    /**
     * The name said "returns null" because that is how the finder's own
     * signature reads, but the scope guard runs first: a tenant asking about a
     * vendor it has no approved relationship with is answered **404**, never a
     * null it could tell apart from an empty result. That is the project's
     * rule — an out-of-scope record is indistinguishable from a missing one —
     * and it is what the isolation this case exists to pin depends on.
     */
    public function test_cross_tenant_settlement_is_answered_not_found(): void
    {
        [$tenantA, $vendorA, $currencyA] = $this->seedRelationship();
        [$tenantB] = $this->seedRelationship();

        $statement = Settlement::factory()->create([
            'tenant_id' => $tenantA->id,
            'vendor_id' => $vendorA->id,
            'currency_id' => $currencyA->id,
            // `SettlementStatus` is an int-backed enum; the string 'closed'
            // threw on the cast before the isolation check could run.
            'status' => SettlementStatus::CLOSED->value,
        ]);

        // Tenant B has an approved link with its own vendor; asking for A's
        // settlement under tenant B's scope must miss.
        $this->expectException(NotFoundHttpException::class);

        $this->service->findSettlementForVendor($tenantB->id, $vendorA->id, $statement->id);
    }

    public function test_cross_vendor_payout_returns_null(): void
    {
        [$tenantA, $vendorA, $currencyA] = $this->seedRelationship();
        [, $vendorB] = $this->seedRelationship(seedTenant: $tenantA);

        $payout = Payout::factory()->create([
            'tenant_id' => $tenantA->id,
            'vendor_id' => $vendorA->id,
            'currency_id' => $currencyA->id,
        ]);

        $found = $this->service->findPayoutForVendor($tenantA->id, $vendorB->id, $payout->id);
        $this->assertNull($found);
    }

    public function test_vendor_payout_search_cannot_match_private_audit_or_provider_fields(): void
    {
        [$tenant, $vendor, $currency] = $this->seedRelationship();
        [, $other] = $this->seedRelationship(seedTenant: $tenant);
        $scope = ['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'currency_id' => $currency->id];
        $statement = Settlement::factory()->closed()->create($scope);
        $private = [
            'note' => 'internal-note-only',
            'failure_reason' => 'internal-failure-only',
            'hold_reason' => 'internal-hold-only',
            'provider_reference' => 'internal-provider-only',
        ];
        $payout = Payout::factory()->create([
            ...$scope, ...$private,
            'settlement_id' => $statement->id,
            'transfer_reference' => 'public-transfer-id',
        ]);

        foreach ($private as $field => $term) {
            $filters = ['search' => $term];
            self::assertSame(0, $this->service->listPayoutsForVendor($tenant->id, $vendor->id, $filters)->total(), $field);
            self::assertSame(1, $this->service->listPayouts($tenant->id, $filters)->total(), $field);
            self::assertSame(1, $this->service->listAllPayouts($filters)->total(), $field);
        }
        foreach ([$payout->provider, $payout->payout_number, $payout->transfer_reference, $statement->settlement_number] as $term) {
            $filters = ['search' => $term, 'settlementId' => $statement->id, 'status' => $payout->status->value];
            self::assertSame(1, $this->service->listPayoutsForVendor($tenant->id, $vendor->id, $filters)->total(), $term);
            self::assertSame(0, $this->service->listPayoutsForVendor($tenant->id, $other->id, $filters)->total(), $term);
        }
    }

    public function test_unapproved_relationship_aborts_404(): void
    {
        [$tenant, $vendor, $currency] = $this->seedRelationship(approved: false);

        try {
            $this->service->listSettlementsForVendor($tenant->id, $vendor->id);
            $this->fail('Expected 404 for unapproved relationship.');
        } catch (\Throwable $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    // --- Helpers -------------------------------------------------------

    /**
     * @return array{0: Tenant, 1: Vendor, 2: Currency}
     */
    private function seedRelationship(?Tenant $seedTenant = null, bool $approved = true): array
    {
        $tenant = $seedTenant ?? Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $currency = Currency::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => $approved ? 2 : 1,
            'commission_percentage' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenant, $vendor, $currency];
    }
}
