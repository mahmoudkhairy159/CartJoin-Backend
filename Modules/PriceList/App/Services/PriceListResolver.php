<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\DTOs\ContractBuyer;
use Modules\PriceList\App\DTOs\PriceListPrice;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Models\PriceList;
use Modules\Product\App\Contracts\SellableVariantReadInterface;

final class PriceListResolver implements PriceListResolverInterface
{
    public function __construct(
        private readonly PriceListPolicy $policy,
        private readonly SellableVariantReadInterface $variants,
        private readonly ContractCatalogInterface $catalog,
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

        $groupIds = $buyerId === null ? [] : $this->eligibleGroupIds($tenantId, $buyerId);
        $buyer = $this->catalog->buyer($tenantId, $buyerId);
        $lists = $this->eligibleLists($tenantId, $currency, $groupIds, $evaluatedAt, $buyer);
        if (! $this->usesCatalogPriority($tenantId, $buyer)) {
            $lists = $groupIds !== [] && ! $this->policy->usesLegacyGroupSelection($tenantId)
                ? $this->groupListsWithPublicFallback($lists)
                : $this->latestList($lists);
        }

        return $this->matchingEntries($lists, $variants)
            ->whereNotNull('lists.version_id')
            ->where('entries.min_quantity', '>', $quantity)
            ->where('entries.min_quantity', '<=', 1000)
            ->distinct()->orderBy('entries.min_quantity')->limit(8)->pluck('entries.min_quantity')
            ->map(static fn ($value): int => (int) $value)->all();
    }

    public function buyerBelongsToGroup(int $tenantId, int $buyerId, int $groupId): bool
    {
        return in_array($groupId, $this->eligibleGroupIds($tenantId, $buyerId), true);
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

        $groupIds = $buyerId === null ? [] : $this->eligibleGroupIds($tenantId, $buyerId);
        $contractBuyer ??= $this->catalog->buyer($tenantId, $buyerId);
        $eligibleLists = $this->eligibleLists($tenantId, $currency, $groupIds, $evaluatedAt, $contractBuyer, $previewList, $previewVersion);
        $catalogPriority = $this->usesCatalogPriority($tenantId, $contractBuyer);
        $groupRanking = ! $catalogPriority && $groupIds !== [];
        $usePriority = $catalogPriority || ($groupRanking && ! $this->policy->usesLegacyGroupSelection($tenantId));
        $compare = $previewList === null && $this->policy->shouldCompareSelection($tenantId);
        $old = (! $usePriority || $compare)
            ? $this->rankedPrices($this->latestList(clone $eligibleLists), $variants, $quantity, false) : [];
        $new = ($usePriority || $compare)
            ? $this->rankedPrices(
                $groupRanking ? $this->groupListsWithPublicFallback($eligibleLists) : $eligibleLists,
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

    /** @return int[] */
    private function eligibleGroupIds(int $tenantId, int $userId): array
    {
        return DB::table('user_group_members')
            ->join('user_groups', 'user_groups.id', '=', 'user_group_members.user_group_id')
            ->join('tenant_customers', function ($join): void {
                $join->on('tenant_customers.tenant_id', '=', 'user_groups.tenant_id')
                    ->on('tenant_customers.user_id', '=', 'user_group_members.user_id');
            })
            ->join('users', 'users.id', '=', 'user_group_members.user_id')
            ->where('user_groups.tenant_id', $tenantId)
            ->whereNull('user_groups.archived_at')
            ->whereColumn('user_group_members.tenant_customer_id', 'tenant_customers.id')
            ->whereNull('user_group_members.segment_version_id')
            ->where('user_group_members.user_id', $userId)
            ->where('users.is_guest', 0)
            ->where('users.is_active', 1)
            ->where('users.blocked', 0)
            ->whereNull('users.deleted_by_user_at')
            ->where('tenant_customers.is_active', 1)
            ->where('tenant_customers.blocked', 0)
            ->pluck('user_group_members.user_group_id')
            ->map(static fn ($id): int => (int) $id)->all();
    }

    private function eligibleLists(
        int $tenantId,
        string $currency,
        array $groupIds,
        DateTimeInterface $evaluatedAt,
        ContractBuyer $buyer,
        ?int $previewList = null,
        ?int $previewVersion = null,
    ): Builder
    {
        $localDate = $this->policy->localDate($tenantId, $evaluatedAt);

        return $this->effectiveLists($tenantId, $evaluatedAt, $previewList, $previewVersion)
            ->join('currencies', 'currencies.id', '=', 'lists.currency_id')
            ->where('lists.is_active', 1)
            ->where('currencies.code', $currency)->where('currencies.is_active', 1)
            ->where(fn (Builder $query) => $query->whereNull('lists.company_id')->orWhere('lists.company_id', $buyer->companyId))
            ->where(fn (Builder $query) => $query->whereNull('lists.location_id')->orWhere('lists.location_id', $buyer->locationId))
            ->where(fn (Builder $query) => $query->whereNull('lists.channel_id')->orWhere('lists.channel_id', $buyer->channelId))
            ->where(function (Builder $query) use ($groupIds): void {
                $query->where(fn (Builder $public) => $public
                    ->where('lists.audience_type', PriceListAudience::TENANT_WIDE->value)
                    ->whereNull('lists.user_group_id'));

                if ($groupIds !== []) {
                    $query->orWhere(fn (Builder $private) => $private
                        ->where('lists.audience_type', PriceListAudience::CUSTOMER_GROUP->value)
                        ->whereIntegerInRaw('lists.user_group_id', $groupIds));
                }
            })
            ->where(fn (Builder $query) => $query->whereNull('lists.valid_from')->orWhereDate('lists.valid_from', '<=', $localDate))
            ->where(fn (Builder $query) => $query->whereNull('lists.valid_to')->orWhereDate('lists.valid_to', '>=', $localDate));
    }

    private function effectiveLists(int $tenantId, DateTimeInterface $at, ?int $previewList, ?int $previewVersion): Builder
    {
        $headers = PriceList::withoutActiveScope()->where('price_lists.tenant_id', $tenantId);
        $columns = ['revision', 'audience_type', 'user_group_id', 'priority', 'currency_id', 'is_active', 'valid_from', 'valid_to'];
        $assignmentColumns = ['company_id', 'location_id', 'channel_id', 'vendor_terms_required'];
        $legacy = (clone $headers)->select(['id', ...$columns])->selectRaw('NULL as version_id, NULL as percentage_adjustment, NULL as company_id, NULL as location_id, NULL as channel_id, 0 as vendor_terms_required')
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('price_list_versions')
                ->whereColumn('price_list_versions.price_list_id', 'price_lists.id')
                ->where('price_list_versions.tenant_id', $tenantId))->toBase();

        $versionColumns = ['price_list_id as id', ...$columns, 'id as version_id', 'percentage_adjustment', ...$assignmentColumns];
        $versions = DB::table('price_list_versions')->where('tenant_id', $tenantId)
            ->whereIn('price_list_id', $headers->select('price_lists.id'));
        $cutoff = DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        $ranked = (clone $versions)->whereNotNull('published_at')->whereNull('cancelled_at')->where('activates_at', '<=', $cutoff)
            ->select($versionColumns)
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY price_list_id ORDER BY activates_at DESC, price_list_versions.id DESC) as version_rank');

        if ($previewList !== null) {
            $legacy->where('price_lists.id', '<>', $previewList);
            $ranked->where('price_list_id', '<>', $previewList);
        }

        $legacy->unionAll(DB::query()->fromSub($ranked, 'versions')->where('version_rank', 1)
            ->select(['id', ...$columns, 'version_id', 'percentage_adjustment', ...$assignmentColumns]));
        if ($previewVersion !== null) {
            $legacy->unionAll($versions->where('price_list_id', $previewList)->where('id', $previewVersion)->select($versionColumns));
        }

        return DB::query()->fromSub($legacy, 'lists');
    }

    private function latestList(Builder $lists): Builder
    {
        return DB::query()->fromSub($lists->select('lists.*')->orderByDesc('lists.id')->limit(1), 'lists');
    }

    private function groupListsWithPublicFallback(Builder $lists): Builder
    {
        $publicList = $this->latestList((clone $lists)->where('lists.audience_type', PriceListAudience::TENANT_WIDE->value));
        $groupLists = $lists->select('lists.*')->where('lists.audience_type', PriceListAudience::CUSTOMER_GROUP->value);

        return DB::query()->fromSub($groupLists->unionAll($publicList), 'lists');
    }

    /** @param array<int, int|null> $variants Variant IDs mapped to their vendors. */
    private function matchingEntries(Builder $lists, array $variants): Builder
    {
        $variantIds = array_keys($variants);
        $tenantVariants = array_keys(array_filter($variants, static fn ($vendor): bool => $vendor === null));
        $original = DB::table('price_list_items')->whereIn('variant_id', $variantIds)
            ->select('id', 'variant_id', 'price', 'price_list_id')->selectRaw('COALESCE(min_quantity, 1) as min_quantity, NULL as version_id, NULL as vendor_agreement');
        $versioned = DB::table('price_list_version_items as items')
            ->join('price_list_versions as item_version', 'item_version.id', '=', 'items.price_list_version_id')
            ->whereIn('items.variant_id', $variantIds)
            ->select('items.id', 'items.variant_id', 'items.price', 'item_version.price_list_id', 'items.min_quantity', 'items.price_list_version_id as version_id', 'items.vendor_agreement');

        return $lists->joinSub($original->unionAll($versioned), 'entries', function (JoinClause $join): void {
            $join->on('entries.price_list_id', '=', 'lists.id')->where(fn (Builder $query) => $query
                ->whereColumn('entries.version_id', 'lists.version_id')
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('entries.version_id')->whereNull('lists.version_id')));
        })->join('product_variants as priced_variant', 'priced_variant.id', '=', 'entries.variant_id')
            ->join('products as priced_product', 'priced_product.id', '=', 'priced_variant.product_id')
            ->where(fn (Builder $query) => $query->where(fn (Builder $unsigned) => $unsigned->whereNull('entries.vendor_agreement')
                ->where(fn (Builder $scope) => $scope->where('lists.vendor_terms_required', 0)->orWhereNull('priced_product.vendor_id')))
                ->orWhereRaw("CAST(JSON_EXTRACT(entries.vendor_agreement, '$.vendor_id') AS UNSIGNED) = priced_product.vendor_id"))
            ->where(fn (Builder $query) => $query->whereNotNull('entries.price')->orWhere(fn (Builder $included) => $included
            ->whereNotNull('lists.percentage_adjustment')->where('entries.min_quantity', 1)->whereIn('entries.variant_id', $tenantVariants)));
    }

    private function rankedPrices(Builder $lists, array $variants, int $quantity, bool $prioritize): array
    {
        $order = $prioritize ? 'CASE WHEN lists.location_id IS NOT NULL THEN 4 WHEN lists.company_id IS NOT NULL THEN 3 ELSE lists.audience_type END DESC, CASE WHEN lists.channel_id IS NOT NULL THEN 1 ELSE 0 END DESC, lists.priority DESC, lists.id DESC, ' : '';
        $ranked = $this->matchingEntries($lists, $variants)->where('entries.min_quantity', '<=', $quantity)
            ->select('entries.id', 'entries.variant_id', 'entries.price', 'entries.price_list_id', 'entries.min_quantity', 'lists.revision', 'lists.version_id', 'lists.percentage_adjustment', 'entries.vendor_agreement')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY entries.variant_id ORDER BY '.$order.'entries.min_quantity DESC) as item_rank');

        $items = DB::query()->fromSub($ranked, 'ranked_price_list_items')->where('item_rank', 1)->get();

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
