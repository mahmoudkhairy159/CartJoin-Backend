<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\Contracts\PriceListRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListVersionRepositoryInterface;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementInterface;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementRepositoryInterface;
use Modules\PriceList\App\Enums\PriceListFundingOwner;
use Modules\PriceList\App\Enums\VendorAgreementState;
use Modules\PriceList\App\Exceptions\PriceListRevisionConflict;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVendorProposal;
use Modules\PriceList\App\Models\PriceListVersion;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;

final readonly class VendorPriceListAgreementService implements VendorPriceListAgreementInterface
{
    public function __construct(
        private PriceListRepositoryInterface $lists,
        private VendorPriceListAgreementRepositoryInterface $agreements,
        private PriceListVersionRepositoryInterface $versions,
        private ContractCatalogInterface $catalog,
        private CommercePolicyInterface $commerce,
        private AuditLogServiceInterface $audit,
    ) {}

    public function request(int $tenantId, int $listId, int $actorId, array $data): PriceListVendorProposal
    {
        abort_unless($this->catalog->enabled($tenantId), 404);

        return DB::transaction(function () use ($tenantId, $listId, $actorId, $data): PriceListVendorProposal {
            $list = $this->lists->lockForWrite($listId);
            abort_unless((int) $list->tenant_id === $tenantId, 404);
            $draft = $this->versions->lockDraft($list) ?? abort(404);
            if ((int) $draft->revision !== (int) $data['expected_revision']) {
                throw new PriceListRevisionConflict((int) $draft->revision);
            }
            $variant = (int) $data['variant_id'];
            $vendor = $this->lists->variantOwners($tenantId, [$variant])->get($variant)?->vendor_id;
            abort_unless($vendor !== null && $this->commerce->canSellVendor($tenantId, (int) $vendor), 404);
            $terms = $this->terms($draft, $variant);
            $floor = bcadd((string) $data['unit_floor'], '0', 2);
            $funding = bcadd((string) ($data['tenant_funding_per_unit'] ?? '0'), '0', 2);
            $owner = PriceListFundingOwner::from((int) ($data['funding_owner'] ?? PriceListFundingOwner::VENDOR->value));
            if (($owner === PriceListFundingOwner::TENANT) !== (bccomp($funding, '0', 2) > 0)) {
                throw ValidationException::withMessages(['tenant_funding_per_unit' => __('pricelist::contracts.funding_amount')]);
            }
            $this->validateFloor($terms, $floor);
            $stacking = (bool) $data['allow_stacking'];
            $hash = $this->hash((int) $vendor, $terms, $floor, $owner, $funding, $stacking);
            $base = ['tenant_id' => $tenantId, 'price_list_version_id' => $draft->id, 'variant_id' => $variant, 'terms_hash' => $hash];
            $proposal = $this->agreements->matchingTerms($tenantId, (int) $draft->id, $variant, $hash);
            if ($proposal !== null) {
                abort_unless($this->agreements->isLatest($proposal), 409, __('pricelist::contracts.changed_terms'));

                return $proposal;
            }
            $proposal = new PriceListVendorProposal;
            $proposal->forceFill([...$base, 'vendor_id' => (int) $vendor, 'terms' => $terms,
                'state' => VendorAgreementState::PENDING, 'unit_floor' => $floor, 'funding_owner' => $owner,
                'tenant_funding_per_unit' => $funding, 'allow_stacking' => $stacking, 'requested_by' => $actorId]);
            $this->agreements->persist($proposal);
            $this->audit->record('price-list.vendor-agreement-requested', $proposal, $this->frozen($proposal), auth('tenant-api')->user());

            return $proposal;
        }, 3);
    }

    public function forList(int $tenantId, int $listId, int $perPage): LengthAwarePaginator
    {
        $list = $this->lists->findScoped($listId);
        abort_unless((int) $list->tenant_id === $tenantId, 404);

        return $this->agreements->forList($list, $perPage);
    }

    public function forVendor(int $tenantId, int $vendorId, int $perPage): LengthAwarePaginator
    {
        return $this->agreements->forVendor($tenantId, $vendorId, $perPage);
    }

    public function decide(int $tenantId, int $vendorId, int $proposalId, int $actorId, bool $approve): PriceListVendorProposal
    {
        abort_unless($this->catalog->enabled($tenantId), 404);
        $proposal = $this->agreements->proposal($tenantId, $vendorId, $proposalId);
        $version = $this->agreements->version($tenantId, (int) $proposal->price_list_version_id);

        return DB::transaction(function () use ($tenantId, $vendorId, $actorId, $approve, $version, $proposalId): PriceListVendorProposal {
            // Lock the list before its draft or proposal, as publication does.
            $list = $this->lists->lockForWrite((int) $version->price_list_id);
            abort_unless((int) $list->tenant_id === $tenantId, 404);
            $version = $this->agreements->version($tenantId, (int) $version->id, lockList: (int) $list->id);
            $proposal = $this->agreements->proposal($tenantId, $vendorId, $proposalId, lockVersion: (int) $version->id);
            $next = $approve ? VendorAgreementState::APPROVED : VendorAgreementState::DECLINED;
            if ($proposal->state === $next) {
                return $proposal;
            }
            $owner = $this->lists->variantOwners($tenantId, [(int) $proposal->variant_id])->get((int) $proposal->variant_id)?->vendor_id;
            abort_unless((int) $owner === $vendorId && $this->commerce->canSellVendor($tenantId, $vendorId), 404);
            abort_if($version->published_at !== null || $proposal->state !== VendorAgreementState::PENDING
                || ! $this->agreements->isLatest($proposal) || ! $this->matches($proposal, $version), 409,
                __('pricelist::contracts.changed_terms'));
            $proposal->forceFill(['state' => $next, 'decided_by' => $actorId, 'decided_at' => now()]);
            $this->agreements->persist($proposal);
            $this->audit->record('price-list.vendor-agreement-'.strtolower($next->name), $proposal, $this->frozen($proposal), auth('vendor-api')->user());

            return $proposal;
        }, 3);
    }

    public function freeze(PriceList $list, PriceListVersion $version, bool $rollback): bool
    {
        $tenantId = (int) $list->tenant_id;
        if (! $version->is_active || (! $this->catalog->enabled($tenantId) && ! $this->agreements->agreementsExist($list)
            && $version->company_id === null && $version->location_id === null && $version->channel_id === null)) {
            return false;
        }
        $this->agreements->eachVariantBatch($version, function ($rows) use ($tenantId, $version, $rollback): void {
            $owners = $this->lists->variantOwners($tenantId, $rows->pluck('variant_id')->map(fn ($id): int => (int) $id)->all());
            foreach ($rows as $row) {
                $id = (int) $row->variant_id;
                $vendor = $owners->get($id)?->vendor_id;
                if ($vendor === null) {
                    continue;
                }
                $agreement = $rollback ? $this->agreements->frozenTerms($version, $id) : $this->preview($version, $id);
                if (! $this->commerce->canSellVendor($tenantId, (int) $vendor) || (int) ($agreement['vendor_id'] ?? 0) !== (int) $vendor) {
                    throw ValidationException::withMessages(['items' => __('pricelist::contracts.approval_required', ['sku' => $id])]);
                }
                $this->agreements->storeAgreement($version, $id, $agreement);
            }
        });

        return true;
    }

    public function preview(PriceListVersion $version, int $variantId): ?array
    {
        $proposal = $this->agreements->latestProposal($version, $variantId);

        return $proposal?->state === VendorAgreementState::APPROVED && $this->matches($proposal, $version)
            ? $this->frozen($proposal) : null;
    }

    private function matches(PriceListVendorProposal $proposal, PriceListVersion $version): bool
    {
        return hash_equals($proposal->terms_hash, $this->hash((int) $proposal->vendor_id, $this->terms($version, (int) $proposal->variant_id),
            $proposal->unit_floor, $proposal->funding_owner, $proposal->tenant_funding_per_unit, $proposal->allow_stacking));
    }

    private function terms(PriceListVersion $version, int $variantId): array
    {
        $scope = [];
        foreach (['currency_id', 'audience_type', 'user_group_id', 'company_id', 'location_id', 'channel_id'] as $field) {
            $value = $version->getRawOriginal($field);
            $scope[$field] = $value === null ? null : (int) $value;
        }

        return [...$scope, 'currency_code' => $this->agreements->currencyCode($version), 'priority' => (int) $version->priority,
            'is_active' => (bool) $version->is_active,
            'valid_from' => $version->valid_from?->toDateString(), 'valid_to' => $version->valid_to?->toDateString(),
            'tiers' => $this->agreements->tiers($version, $variantId)
                ->map(fn ($row): array => ['min_quantity' => (int) $row->min_quantity, 'price' => $row->price])->all()];
    }

    private function validateFloor(array $terms, string $floor): void
    {
        if ($terms['tiers'] === [] || collect($terms['tiers'])->contains(fn (array $tier): bool => $tier['price'] === null || bccomp($tier['price'], $floor, 2) < 0)) {
            throw ValidationException::withMessages(['unit_floor' => __('pricelist::contracts.floor_violation')]);
        }
    }

    private function hash(int $vendorId, array $terms, string $floor, PriceListFundingOwner $owner, string $funding, bool $stacking): string
    {
        return hash('sha256', json_encode([$vendorId, $terms, $floor, $owner->value, $funding, $stacking], JSON_THROW_ON_ERROR));
    }

    private function frozen(PriceListVendorProposal $proposal): array
    {
        return ['proposal_id' => (int) $proposal->id, 'vendor_id' => (int) $proposal->vendor_id, 'unit_floor' => $proposal->unit_floor,
            'funding_owner' => $proposal->funding_owner->value, 'tenant_funding_per_unit' => $proposal->tenant_funding_per_unit,
            'allow_stacking' => $proposal->allow_stacking, 'terms_hash' => $proposal->terms_hash, 'approved_at' => $proposal->decided_at?->toISOString()];
    }
}
