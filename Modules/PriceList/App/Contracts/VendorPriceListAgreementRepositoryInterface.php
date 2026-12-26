<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVendorProposal;
use Modules\PriceList\App\Models\PriceListVersion;

interface VendorPriceListAgreementRepositoryInterface
{
    public function agreementsExist(PriceList $list): bool;

    public function storeAgreement(PriceListVersion $version, int $variantId, array $data): void;

    public function matchingTerms(int $tenantId, int $versionId, int $variantId, string $hash): ?PriceListVendorProposal;

    public function persist(PriceListVendorProposal $proposal): void;

    public function forList(PriceList $list, int $perPage): LengthAwarePaginator;

    public function forVendor(int $tenantId, int $vendorId, int $perPage): LengthAwarePaginator;

    public function proposal(int $tenantId, int $vendorId, int $proposalId, ?int $lockVersion = null): PriceListVendorProposal;

    public function version(int $tenantId, int $versionId, ?int $lockList = null): PriceListVersion;

    public function eachVariantBatch(PriceListVersion $version, callable $callback): void;

    public function frozenTerms(PriceListVersion $version, int $variantId): ?array;

    public function latestProposal(PriceListVersion $version, int $variantId): ?PriceListVendorProposal;

    public function currencyCode(PriceListVersion $version): ?string;

    public function tiers(PriceListVersion $version, int $variantId): Collection;

    public function isLatest(PriceListVendorProposal $proposal): bool;
}
