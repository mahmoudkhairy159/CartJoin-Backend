<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\MarketplaceOps\App\Contracts\OperationsRepositoryInterface;
use Modules\Product\App\Contracts\VendorOfferVisibilityInterface;
use Modules\Product\App\Contracts\VendorPublicationRequirementsInterface;
use Modules\Product\App\Models\Product;

/** Supplies operational gates to Product without making the producer depend on MarketplaceOps. */
final class VendorPublicationRequirements implements VendorOfferVisibilityInterface, VendorPublicationRequirementsInterface
{
    public function __construct(private readonly OperationsRepositoryInterface $repository) {}

    public function apply(Builder $products): Builder
    {
        return $this->repository->requireCurrentPublicationEvidence($products);
    }

    public function assertEligible(Product $product): void
    {
        if ($product->vendor_id === null) {
            return;
        }
        DB::transaction(function () use ($product): void {
            $tenantId = (int) $product->tenant_id;
            $vendorId = (int) $product->vendor_id;
            $this->repository->lockTenant($tenantId);
            $policy = $this->repository->latestPolicy($tenantId);
            if (! $policy) {
                return;
            }
            $errors = [];
            $acceptance = $this->repository->acceptance($tenantId, $vendorId, (int) $policy->id);
            if (! $acceptance || ! hash_equals($policy->policy_hash, $acceptance->policy_hash)) {
                $errors[] = __('marketplaceops::app.errors.publication_acceptance', ['version' => $policy->version]);
            }
            foreach ($this->repository->missingPublicationEvidence($vendorId, $policy->required_document_types ?? [], $policy->required_expiry_types ?? []) as $type) {
                $errors[] = __('marketplaceops::app.errors.publication_document', ['type' => __('marketplaceops::app.document_types.'.$type)]);
            }
            if ($errors !== []) {
                throw ValidationException::withMessages(['status' => $errors]);
            }
        }, 3);
    }
}
