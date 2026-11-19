<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Contracts\MerchantLifecycleOfferReadInterface;
use Modules\Product\App\Contracts\MerchantOfferEvidenceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\MerchantOfferObservation;
use Modules\Product\App\Models\Product;
use Modules\Product\Database\Factories\ProductFactory;
use Modules\Tenant\App\Models\Tenant;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class MerchantLifecycleOfferTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private CarbonImmutable $inception;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-01T09:00:00.000000Z'));
        DB::table('merchant_offer_rollout')->where('id', 1)->update(['recorded_at' => '2026-10-01 00:00:00.000000']);
        $this->tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->inception = CarbonImmutable::now('UTC');
    }

    public function test_public_coverage_rollout_is_utc_iso_with_microseconds_without_rewriting_storage(): void
    {
        $stored = '2026-10-01 00:00:00.123456';
        DB::table('merchant_offer_rollout')->where('id', 1)->update(['recorded_at' => $stored]);
        $result = $this->read();
        self::assertSame('2026-10-01T00:00:00.123456+00:00', $result['coverage']['source_rollout_at']);
        self::assertSame($stored, DB::table('merchant_offer_rollout')->where('id', 1)->value('recorded_at'));
    }

    public function test_actual_positive_variant_records_first_eligible_scope_and_microseconds(): void
    {
        $product = $this->product();
        self::assertSame('not_observed', $this->read()['eligible_offer']['state']);
        $this->travelTo(CarbonImmutable::parse('2026-11-01T09:05:01.501234Z'));
        $product->variants()->firstOrFail()->update(['price' => '25.00']);
        $result = $this->read();
        self::assertSame('observed', $result['eligible_offer']['state']);
        self::assertTrue($result['eligible_offer']['first_proven']);
        self::assertSame('2026-11-01T09:05:01.501234+00:00', $result['eligible_offer']['occurred_at']);
        self::assertDatabaseCount('merchant_offer_observations', 1);
        $product->update(['sort_order' => 3]);
        self::assertDatabaseCount('merchant_offer_observations', 1);
        $product->delete();
        self::assertSame($result['eligible_offer'], $this->read()['eligible_offer']);
    }

    public function test_strict_cutoff_excludes_an_equal_time_observation(): void
    {
        $product = $this->product();
        $this->travelTo(CarbonImmutable::parse('2026-11-02T00:00:00.000000Z'));
        $product->variants()->firstOrFail()->update(['price' => '15.00']);
        self::assertSame('not_observed', $this->read()['eligible_offer']['state']);
        self::assertSame('observed', $this->read('2026-11-03T00:00:00Z')['eligible_offer']['state']);
    }

    public function test_actual_variant_transaction_rollback_cannot_publish_a_milestone(): void
    {
        $product = $this->product();
        try {
            DB::transaction(function () use ($product): void {
                $product->variants()->firstOrFail()->update(['price' => '10.00']);
                throw new \RuntimeException('Controlled producer rollback');
            });
            self::fail('Expected producer rollback');
        } catch (\RuntimeException $error) {
            self::assertSame('Controlled producer rollback', $error->getMessage());
        }
        self::assertDatabaseCount('merchant_offer_observations', 0);
        self::assertSame('0.00', $product->variants()->firstOrFail()->price);
        self::assertSame('not_observed', $this->read()['eligible_offer']['state']);
    }

    public function test_scheduled_visibility_is_observed_without_fabricating_earlier_onset(): void
    {
        $product = $this->product(['published_at' => '2026-11-03 00:00:00']);
        $product->variants()->firstOrFail()->update(['price' => '10.00']);
        self::assertDatabaseCount('merchant_offer_observations', 0);
        $this->travelTo(CarbonImmutable::parse('2026-11-04T09:00:00Z'));
        app(MerchantOfferEvidenceInterface::class)->reconcilePage($this->tenant->id);
        $fact = $this->read('2026-11-05T00:00:00Z')['eligible_offer'];
        self::assertSame('observed', $fact['state']);
        self::assertFalse($fact['first_proven']);
        self::assertStringStartsWith('2026-11-04T09:00:00.', $fact['occurred_at']);
    }

    public function test_test_origin_does_not_poison_a_later_genuine_offer(): void
    {
        config(['product.merchant_lifecycle_test_tenant_ids' => [$this->tenant->id]]);
        $test = $this->product();
        $test->variants()->firstOrFail()->update(['price' => '5.00']);
        config(['product.merchant_lifecycle_test_tenant_ids' => []]);
        $this->travelTo(CarbonImmutable::parse('2026-11-01T10:00:00Z'));
        $genuine = $this->product();
        $genuine->variants()->firstOrFail()->update(['price' => '7.00']);
        $result = $this->read();
        self::assertSame(1, $result['coverage']['test_excluded']);
        self::assertSame('observed', $result['eligible_offer']['state']);
        self::assertStringStartsWith('2026-11-01T10:00:00.', $result['eligible_offer']['occurred_at']);
    }

    public function test_receipts_are_immutable_and_wrong_tenant_is_not_found(): void
    {
        $product = $this->product();
        $product->variants()->firstOrFail()->update(['price' => '5.00']);
        try {
            MerchantOfferObservation::firstOrFail()->update(['occurred_at' => now()->subYear()]);
            self::fail('Expected immutable source receipt');
        } catch (\LogicException $error) {
            self::assertStringContainsString('immutable', $error->getMessage());
        }
        $other = Tenant::factory()->create();
        try {
            app(MerchantLifecycleOfferReadInterface::class)->forMerchant($other->id, null, $this->inception, now()->toImmutable());
            self::fail('Expected scoped missing resource');
        } catch (HttpException $error) {
            self::assertSame(404, $error->getStatusCode());
        }
    }

    public function test_unrelated_edit_after_service_restoration_does_not_invent_eligibility_onset(): void
    {
        $product = $this->product();
        $this->tenant->update(['is_active' => 0]);
        $product->variants()->firstOrFail()->update(['price' => '10.00']);
        self::assertDatabaseCount('merchant_offer_observations', 0);
        $this->travelTo(CarbonImmutable::parse('2026-11-01T10:00:00Z'));
        $this->tenant->update(['is_active' => 1]);
        $this->travelTo(CarbonImmutable::parse('2026-11-01T11:00:00Z'));
        $product->update(['sort_order' => 8]);
        $result = $this->read();
        self::assertSame('observed', $result['eligible_offer']['state']);
        self::assertFalse($result['eligible_offer']['first_proven']);
        self::assertFalse($result['eligible_offer']['coverage_complete']);
        self::assertSame('unknown_onset', $result['coverage']['reason']);
    }

    public function test_later_product_deletion_cannot_erase_frozen_rollout_uncertainty(): void
    {
        $migration = require module_path('Product', 'Database/migrations/2026_11_19_100100_create_merchant_offer_observations.php');
        $migration->down();
        $product = $this->product();
        $product->variants()->firstOrFail()->update(['price' => '10.00']);
        $migration->up();
        self::assertDatabaseCount('merchant_product_origins', 0);
        self::assertSame(1, $this->read()['coverage']['unknown_baseline']);
        $product->delete();
        self::assertSame(1, $this->read()['coverage']['unknown_baseline']);
        self::assertSame('unknown', $this->read()['eligible_offer']['state']);
    }

    private function product(array $overrides = []): Product
    {
        return ProductFactory::new()->create(['tenant_id' => $this->tenant->id,
            'status' => ProductStatus::ACTIVE, 'published_at' => now(), ...$overrides]);
    }

    private function read(string $asOf = '2026-11-02T00:00:00Z'): array
    {
        return app(MerchantLifecycleOfferReadInterface::class)->forMerchant($this->tenant->id, null,
            $this->inception, CarbonImmutable::parse($asOf));
    }
}
