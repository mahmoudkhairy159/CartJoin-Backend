<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\Contracts\PriceListPolicyInterface;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\PriceList\App\Contracts\PriceListSelectionRepositoryInterface;
use Modules\PriceList\App\DTOs\ContractBuyer;
use Modules\PriceList\App\DTOs\PriceListPrice;
use Modules\Product\App\Contracts\SellableVariantReadInterface;

final class PriceListResolver implements PriceListResolverInterface
{
    public function __construct(
        private readonly PriceListPolicyInterface $policy,
        private readonly SellableVariantReadInterface $variants,
        private readonly ContractCatalogInterface $catalog,
        private readonly PriceListSelectionRepositoryInterface $selection,
    ) {}

    public function resolve(
        int $variantId,
        int $tenantId,
        string $currency,
        ?int $userId,
        int $quantity,
        DateTimeInterface $evaluatedAt,
        ?ContractBuyer $contractBuyer = null,
    ): ?PriceListPrice {
        return $this->selectPrices([$variantId], $tenantId, $currency, $userId, $quantity, $evaluatedAt, contractBuyer: $contractBuyer)[$variantId] ?? null;
    }

    public function resolveMany(
        array $variantIds,
        int $tenantId,
        string $currency,
        ?int $userId,
        int $quantity,
        DateTimeInterface $evaluatedAt,
    ): array {
        return $this->selectPrices($variantIds, $tenantId, $currency, $userId, $quantity, $evaluatedAt);
    }

    public function resolveForPreview(
        int $variantId,
        int $tenantId,
        string $currency,
        int $buyerId,
        int $quantity,
        DateTimeInterface $evaluatedAt,
        int $listId,
        int $versionId,
        ?ContractBuyer $contractBuyer = null,
    ): ?PriceListPrice {
        return $this->selectPrices([$variantId], $tenantId, $currency, $buyerId, $quantity, $evaluatedAt, $listId, $versionId, $contractBuyer)[$variantId] ?? null;
    }

    public function futureQuantities(
        int $variantId,
        int $tenantId,
        string $currency,
        ?int $buyerId,
        int $quantity,
        DateTimeInterface $evaluatedAt,
    ): array {
        $variants = $this->variants->sellableVendors($tenantId, [$variantId]);
        if ($variants === []) {
            return [];
        }

        $groupIds = $buyerId === null ? [] : $this->selection->eligibleGroupIds($tenantId, $buyerId);
        $buyer = $this->catalog->buyer($tenantId, $buyerId);
        $lists = $this->selection->eligibleLists($tenantId, $currency, $groupIds, $evaluatedAt, $buyer, $this->policy->localDate($tenantId, $evaluatedAt));
        if (! $this->usesCatalogPriority($tenantId, $buyer)) {
            $lists = $groupIds !== [] && ! $this->policy->usesLegacyGroupSelection($tenantId)
                ? $this->selection->groupListsWithPublicFallback($lists)
                : $this->selection->latestList($lists);
        }

        return $this->selection->futureQuantities($lists, $variants, $quantity);
    }

    public function buyerBelongsToGroup(int $tenantId, int $buyerId, int $groupId): bool
    {
        return in_array($groupId, $this->selection->eligibleGroupIds($tenantId, $buyerId), true);
    }

    private function selectPrices(
        array $variantIds,
        int $tenantId,
        string $currency,
        ?int $buyerId,
        int $quantity,
        DateTimeInterface $evaluatedAt,
        ?int $previewList = null,
        ?int $previewVersion = null,
        ?ContractBuyer $contractBuyer = null,
    ): array {
        if ($quantity < 1 || $variantIds === []) {
            return [];
        }

        $variants = $this->variants->sellableVendors($tenantId, $variantIds, requirePositiveBasePrice: false);
        if ($variants === []) {
            return [];
        }

        $groupIds = $buyerId === null ? [] : $this->selection->eligibleGroupIds($tenantId, $buyerId);
        $contractBuyer ??= $this->catalog->buyer($tenantId, $buyerId);
        $eligibleLists = $this->selection->eligibleLists($tenantId, $currency, $groupIds, $evaluatedAt, $contractBuyer,
            $this->policy->localDate($tenantId, $evaluatedAt), $previewList, $previewVersion);
        $catalogPriority = $this->usesCatalogPriority($tenantId, $contractBuyer);
        $groupRanking = ! $catalogPriority && $groupIds !== [];
        $usePriority = $catalogPriority || ($groupRanking && ! $this->policy->usesLegacyGroupSelection($tenantId));
        $compare = $previewList === null && $this->policy->shouldCompareSelection($tenantId);
        $old = (! $usePriority || $compare)
            ? $this->rankedPrices($this->selection->latestList(clone $eligibleLists), $variants, $quantity, false) : [];
        $new = ($usePriority || $compare)
            ? $this->rankedPrices(
                $groupRanking ? $this->selection->groupListsWithPublicFallback($eligibleLists) : $eligibleLists,
                $variants,
                $quantity,
                true,
            ) : [];

        if ($compare) {
            foreach (array_keys($old + $new) as $variantId) {
                $this->compareSelection($tenantId, $old[$variantId] ?? null, $new[$variantId] ?? null);
            }
        }

        return $usePriority ? $new : $old;
    }

    private function usesCatalogPriority(int $tenantId, ContractBuyer $buyer): bool
    {
        return $this->policy->isPrioritySelectionEnabled($tenantId)
            || $this->catalog->enabled($tenantId)
            || $buyer->companyId !== null
            || $buyer->channelId !== null;
    }

    private function rankedPrices(Builder $lists, array $variants, int $quantity, bool $prioritize): array
    {
        $items = $this->selection->rankedPrices($lists, $variants, $quantity, $prioritize);

        return $this->pricesByVariant($items, $prioritize ? PriceListPrice::ELIGIBLE_ITEM_PRIORITY : PriceListPrice::LATEST_LIST);
    }

    private function pricesByVariant(Collection $items, string $rule): array
    {
        return $items->mapWithKeys(static fn ($item): array => [
            (int) $item->variant_id => new PriceListPrice(
                price: $item->price === null ? null : bcadd((string) $item->price, '0', 2),
                priceListId: (int) $item->price_list_id,
                priceListItemId: (int) $item->id,
                priceListRevision: (int) $item->revision,
                selectionRule: $rule,
                versionId: $item->version_id === null ? null : (int) $item->version_id,
                minimumQuantity: (int) $item->min_quantity,
                percentageAdjustment: $item->price === null ? (string) $item->percentage_adjustment : null,
                vendorAgreement: $item->vendor_agreement === null ? null : json_decode((string) $item->vendor_agreement, true, flags: JSON_THROW_ON_ERROR),
            ),
        ])->all();
    }

    private function compareSelection(int $tenantId, ?PriceListPrice $previous, ?PriceListPrice $prioritized): void
    {
        if ($previous?->priceListItemId === $prioritized?->priceListItemId
            && $previous?->priceListId === $prioritized?->priceListId
            && $previous?->price === $prioritized?->price
            && $previous?->percentageAdjustment === $prioritized?->percentageAdjustment) {
            return;
        }

        Log::info('Price list precedence comparison differed.', [
            'tenant_id' => $tenantId,
            'legacy_override' => $previous !== null,
            'prioritized_override' => $prioritized !== null,
            'price_changed' => $previous?->price !== $prioritized?->price || $previous?->percentageAdjustment !== $prioritized?->percentageAdjustment,
        ]);
    }
}
