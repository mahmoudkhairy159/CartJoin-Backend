<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Contracts\PriceListSelectionRepositoryInterface;
use Modules\PriceList\App\DTOs\ContractBuyer;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Models\PriceList;

final class PriceListSelectionRepository extends CustomBaseRepository implements PriceListSelectionRepositoryInterface
{
    public function model(): string
    {
        return PriceList::class;
    }

    public function futureQuantities(Builder $lists, array $variants, int $quantity): array
    {
        return $this->matchingEntries($lists, $variants)
            ->whereNotNull('lists.version_id')
            ->where('entries.min_quantity', '>', $quantity)
            ->where('entries.min_quantity', '<=', 1000)
            ->distinct()->orderBy('entries.min_quantity')->limit(8)->pluck('entries.min_quantity')
            ->map(static fn ($value): int => (int) $value)->all();
    }

    /** @return int[] */
    public function eligibleGroupIds(int $tenantId, int $userId): array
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

    public function eligibleLists(
        int $tenantId,
        string $currency,
        array $groupIds,
        DateTimeInterface $evaluatedAt,
        ContractBuyer $buyer,
        string $localDate,
        ?int $previewList = null,
        ?int $previewVersion = null,
    ): Builder {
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
        $columns = ['tenant_id', 'revision', 'audience_type', 'user_group_id', 'priority', 'currency_id', 'is_active', 'valid_from', 'valid_to'];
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

    public function latestList(Builder $lists): Builder
    {
        return DB::query()->fromSub($lists->select('lists.*')->orderByDesc('lists.id')->limit(1), 'lists');
    }

    public function groupListsWithPublicFallback(Builder $lists): Builder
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
            ->whereColumn('priced_variant.tenant_id', 'lists.tenant_id')
            ->whereColumn('priced_product.tenant_id', 'lists.tenant_id')
            ->where(fn (Builder $query) => $query->where(fn (Builder $unsigned) => $unsigned->whereNull('entries.vendor_agreement')
                ->where(fn (Builder $scope) => $scope->where('lists.vendor_terms_required', 0)->orWhereNull('priced_product.vendor_id')))
                ->orWhereRaw("CAST(JSON_EXTRACT(entries.vendor_agreement, '$.vendor_id') AS UNSIGNED) = priced_product.vendor_id"))
            ->where(fn (Builder $query) => $query->whereNotNull('entries.price')->orWhere(fn (Builder $included) => $included
                ->whereNotNull('lists.percentage_adjustment')->where('entries.min_quantity', 1)->whereIn('entries.variant_id', $tenantVariants)));
    }

    public function rankedPrices(Builder $lists, array $variants, int $quantity, bool $prioritize): Collection
    {
        $order = $prioritize ? 'CASE WHEN lists.location_id IS NOT NULL THEN 4 WHEN lists.company_id IS NOT NULL THEN 3 ELSE lists.audience_type END DESC, CASE WHEN lists.channel_id IS NOT NULL THEN 1 ELSE 0 END DESC, lists.priority DESC, lists.id DESC, ' : '';
        $ranked = $this->matchingEntries($lists, $variants)->where('entries.min_quantity', '<=', $quantity)
            ->select('entries.id', 'entries.variant_id', 'entries.price', 'entries.price_list_id', 'entries.min_quantity', 'lists.revision', 'lists.version_id', 'lists.percentage_adjustment', 'entries.vendor_agreement')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY entries.variant_id ORDER BY '.$order.'entries.min_quantity DESC) as item_rank');

        return DB::query()->fromSub($ranked, 'ranked_price_list_items')->where('item_rank', 1)->get();
    }
}
