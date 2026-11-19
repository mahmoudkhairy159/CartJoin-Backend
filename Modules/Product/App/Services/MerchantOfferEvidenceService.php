<?php

declare(strict_types=1);

namespace Modules\Product\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Contracts\MerchantLifecycleOfferReadInterface;
use Modules\Product\App\Contracts\MerchantOfferEvidenceInterface;
use Modules\Product\App\Contracts\MerchantOfferEvidenceRepositoryInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Jobs\ObserveMerchantOffers;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;

final readonly class MerchantOfferEvidenceService implements MerchantLifecycleOfferReadInterface, MerchantOfferEvidenceInterface
{
    public function __construct(private MerchantOfferEvidenceRepositoryInterface $records,
        private TenantContextInterface $context, private EntitlementServiceInterface $entitlements) {}

    public function created(Product $product): void
    {
        if ($this->records->available()) {
            $this->scope((int) $product->tenant_id);
            $this->records->retainOrigin($product, $this->test((int) $product->tenant_id), $this->stamp());
        }
    }

    public function consider(Product $product, bool $causalMutation = true): void
    {
        if (! $this->records->available()) {
            return;
        }
        $tenantId = (int) $product->tenant_id;
        $this->scope($tenantId);
        DB::transaction(function () use ($product, $tenantId, $causalMutation): void {
            if (! $this->records->eligible($tenantId, (int) $product->id) || ! $this->entitlements->canStartSales($tenantId)) {
                return;
            }
            $origin = $this->records->origin($tenantId, (int) $product->id);
            $sameOwner = $origin !== null && $origin->vendor_id == $product->vendor_id;
            $time = $this->stamp();
            $this->records->retainOffer(['tenant_id' => $tenantId, 'product_id' => (int) $product->id,
                'vendor_id' => $product->vendor_id, 'owner_key' => $product->vendor_id === null ? 'store' : 'vendor:'.$product->vendor_id,
                'is_test' => (int) ($this->test($tenantId) || (bool) ($origin->is_test ?? false)),
                'onset_proven' => (int) ($causalMutation && $sameOwner), 'occurred_at' => $time, 'recorded_at' => $time]);
        });
    }

    public function updated(Product $product): void
    {
        $before = $product->getOriginal('status');
        $beforePublication = $product->getOriginal('published_at');
        $newPublication = $product->wasChanged('published_at')
            && ($beforePublication === null || CarbonImmutable::parse($beforePublication)->isFuture());
        $becameActive = $product->wasChanged('status') && $before !== ProductStatus::ACTIVE;
        $this->consider($product, $becameActive || $newPublication);
    }

    public function variantSaved(ProductVariant $variant, bool $created): void
    {
        if (! $this->records->available()) {
            return;
        }
        $this->scope((int) $variant->tenant_id);
        $product = $this->records->productForVariant($variant);
        if ($product === null) {
            return;
        }
        $beforePositive = ! $created && (bool) $variant->getOriginal('is_active')
            && bccomp((string) ($variant->getOriginal('price') ?? '0.00'), '0.00', 2) > 0;
        $onset = ! $beforePositive && ! $this->records->otherPositiveVariantExists($variant);
        $this->consider($product, $onset);
    }

    public function forMerchant(int $tenantId, ?int $vendorId, CarbonImmutable $inceptionAt, CarbonImmutable $knowledgeAsOf): array
    {
        $this->scope($tenantId);
        abort_if($vendorId !== null && $vendorId < 1, 422);
        $rollout = $this->records->rolloutAt();
        $legacy = $rollout === null ? 0 : $this->records->legacyCount($tenantId, $vendorId);
        $complete = $rollout !== null && $inceptionAt->gt(CarbonImmutable::parse($rollout, 'UTC')) && $legacy === 0;
        $rows = $rollout === null ? collect() : $this->records->observations($tenantId, $vendorId, $inceptionAt, $knowledgeAsOf);
        $tests = $rollout === null ? 0 : $this->records->testCount($tenantId, $vendorId, $inceptionAt, $knowledgeAsOf);
        $first = $rows->where('is_test', 0)->first();
        $unknownOnset = $first !== null && ! (bool) $first->onset_proven;
        $complete = $complete && ! $unknownOnset;
        $fact = ['state' => $first === null ? ($complete ? 'not_observed' : 'unknown') : 'observed',
            'occurred_at' => $first === null ? null : CarbonImmutable::parse($first->occurred_at, 'UTC')->format('Y-m-d\TH:i:s.uP'),
            'recorded_at' => $first === null ? null : CarbonImmutable::parse($first->recorded_at, 'UTC')->format('Y-m-d\TH:i:s.uP'),
            'first_proven' => $first !== null && $complete && (bool) $first->onset_proven, 'coverage_complete' => $complete];

        return ['eligible_offer' => $fact, 'coverage' => ['complete' => $complete, 'source_rollout_at' => $rollout === null ? null : CarbonImmutable::parse($rollout, 'UTC')->utc()->format('Y-m-d\TH:i:s.uP'),
            'unknown_baseline' => $legacy, 'unknown_time' => $first !== null && ! $first->onset_proven ? 1 : 0,
            'unknown_provenance' => 0, 'test_excluded' => $tests,
            'reason' => $complete ? null : ($rollout === null ? 'source_unavailable' : ($unknownOnset ? 'unknown_onset' : 'legacy_history'))]];
    }

    public function reconcilePage(int $tenantId, int $afterId = 0): array
    {
        $this->scope($tenantId);
        $products = $this->records->products($tenantId, $afterId);
        foreach ($products->take(200) as $product) {
            $this->consider($product, false);
        }

        return ['next' => $products->take(200)->last()?->id ?? $afterId, 'more' => $products->count() > 200];
    }

    public function queueRechecks(): int
    {
        abort_unless($this->context->id() === null, 404);
        if (! $this->records->available()) {
            return 0;
        }
        $after = 0;
        $count = 0;
        do {
            $ids = $this->records->tenants($after);
            foreach ($ids as $id) {
                ObserveMerchantOffers::dispatch($id);
                $after = $id;
                $count++;
            }
        } while (count($ids) === 100);

        return $count;
    }

    private function scope(int $tenantId): void
    {
        abort_unless($tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
    }

    private function test(int $tenantId): bool
    {
        return in_array($tenantId, config('product.merchant_lifecycle_test_tenant_ids', []), true);
    }

    private function stamp(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
    }
}
