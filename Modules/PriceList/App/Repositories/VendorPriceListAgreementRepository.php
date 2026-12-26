<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementRepositoryInterface;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVendorProposal;
use Modules\PriceList\App\Models\PriceListVersion;

final class VendorPriceListAgreementRepository extends CustomBaseRepository implements VendorPriceListAgreementRepositoryInterface
{
    public function model(): string
    {
        return PriceListVendorProposal::class;
    }

    private function proposals(int $tenantId): Builder
    {
        return PriceListVendorProposal::query()->where('tenant_id', $tenantId);
    }

    public function agreementsExist(PriceList $list): bool
    {
        return $list->versions()->where('tenant_id', $list->tenant_id)->where('vendor_terms_required', 1)->exists();
    }

    public function storeAgreement(PriceListVersion $version, int $variantId, array $data): void
    {
        $version->items()->where('variant_id', $variantId)->update([
            'vendor_agreement' => json_encode($data, JSON_THROW_ON_ERROR),
        ]);
    }

    public function matchingTerms(int $tenantId, int $versionId, int $variantId, string $hash): ?PriceListVendorProposal
    {
        return $this->proposals($tenantId)->where('price_list_version_id', $versionId)
            ->where('variant_id', $variantId)->where('terms_hash', $hash)->first();
    }

    public function persist(PriceListVendorProposal $proposal): void
    {
        if (! $proposal->save()) {
            throw new \RuntimeException(__('basemodule::app.update-failed'));
        }
    }

    public function forList(PriceList $list, int $perPage): LengthAwarePaginator
    {
        return $this->page($this->proposals((int) $list->tenant_id)->whereIn('price_list_version_id',
            $list->versions()->where('tenant_id', $list->tenant_id)->select('price_list_versions.id')), $perPage);
    }

    public function forVendor(int $tenantId, int $vendorId, int $perPage): LengthAwarePaginator
    {
        return $this->page($this->proposals($tenantId)->where('vendor_id', $vendorId), $perPage);
    }

    public function proposal(int $tenantId, int $vendorId, int $proposalId, ?int $lockVersion = null): PriceListVendorProposal
    {
        return $this->proposals($tenantId)->where('vendor_id', $vendorId)
            ->when($lockVersion !== null, fn ($query) => $query->where('price_list_version_id', $lockVersion)->lockForUpdate())
            ->findOrFail($proposalId);
    }

    public function version(int $tenantId, int $versionId, ?int $lockList = null): PriceListVersion
    {
        return PriceListVersion::query()->where('tenant_id', $tenantId)
            ->when($lockList !== null, fn ($query) => $query->where('price_list_id', $lockList)->lockForUpdate())
            ->findOrFail($versionId);
    }

    public function eachVariantBatch(PriceListVersion $version, callable $callback): void
    {
        $version->items()->select('variant_id')->distinct()->orderBy('variant_id')->chunk(150, $callback);
    }

    public function frozenTerms(PriceListVersion $version, int $variantId): ?array
    {
        return $version->items()->where('variant_id', $variantId)->first()?->vendor_agreement;
    }

    public function latestProposal(PriceListVersion $version, int $variantId): ?PriceListVendorProposal
    {
        return $this->proposals((int) $version->tenant_id)
            ->where('price_list_version_id', $version->id)->where('variant_id', $variantId)->latest('id')->first();
    }

    public function currencyCode(PriceListVersion $version): ?string
    {
        return $version->currency()->value('code');
    }

    public function tiers(PriceListVersion $version, int $variantId): Collection
    {
        return $version->items()->where('variant_id', $variantId)->orderBy('min_quantity')->get();
    }

    public function isLatest(PriceListVendorProposal $proposal): bool
    {
        return ! $this->proposals((int) $proposal->tenant_id)
            ->where('price_list_version_id', $proposal->price_list_version_id)->where('variant_id', $proposal->variant_id)
            ->where('id', '>', $proposal->id)->exists();
    }

    private function page(Builder $query, int $perPage): LengthAwarePaginator
    {
        return $query->latest('id')->paginate(min(100, max(1, $perPage)));
    }
}
