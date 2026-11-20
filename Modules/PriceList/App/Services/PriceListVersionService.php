<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\PriceList\App\Contracts\ManageContractCatalogInterface;
use Modules\PriceList\App\Contracts\PriceListVersionServiceInterface;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementInterface;
use Modules\PriceList\App\DTOs\PriceListItemPage;
use Modules\PriceList\App\Exceptions\PriceListRevisionConflict;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;
use Modules\PriceList\App\Repositories\PriceListRepository;
use Modules\PriceList\App\Repositories\PriceListVersionRepository;
use Modules\PriceList\App\Support\PriceListTierWriteRules;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;

final class PriceListVersionService implements PriceListVersionServiceInterface
{
    private const VERSION_RELATIONS = ['currency:id,code', 'userGroup:id,tenant_id,name'];

    public function __construct(
        private readonly PriceListRepository $lists,
        private readonly PriceListVersionRepository $versions,
        private readonly PriceListPolicy $policy,
        private readonly TenantContextInterface $tenantContext,
        private readonly AuditLogServiceInterface $audit,
        private readonly CommercePolicyInterface $commercePolicy,
        private readonly ManageContractCatalogInterface $contractCatalog,
        private readonly VendorPriceListAgreementInterface $agreements,
    ) {}

    public function history(int $listId, int $perPage = 15): array
    {
        $list = $this->lists->findScoped($listId);
        $now = CarbonImmutable::now('UTC');
        $versions = $list->versions()->with(self::VERSION_RELATIONS)->withCount('items');

        return [
            'list_revision' => (int) $list->revision,
            'tenant_timezone' => $this->policy->timezoneName((int) $list->tenant_id),
            'active_version_id' => $this->versions->effectiveAt($list, $now)?->id,
            'draft' => (clone $versions)->whereNull('published_at')->first(),
            'versions' => $versions->whereNotNull('published_at')
                ->orderByDesc('activates_at')->orderByDesc('id')->paginate(ApiPagination::limit($perPage)),
        ];
    }

    public function options(int $listId, int $perPage, string $search): LengthAwarePaginator
    {
        $list = $this->lists->findScoped($listId);
        $id = filter_var(ltrim($search, '#'), FILTER_VALIDATE_INT);

        return $list->versions()
            ->when($search !== '', fn ($query) => $query->where('id', $id === false ? 0 : $id))
            ->orderByRaw('published_at IS NOT NULL')
            ->orderByDesc('activates_at')
            ->orderByDesc('id')
            ->paginate(ApiPagination::limit($perPage), ['id'])
            ->through(fn (PriceListVersion $version): array => ['id' => $version->id, 'name' => '#'.$version->id]);
    }

    public function createDraft(array $data): PriceListVersion
    {
        $tenantId = $this->tenantContext->id();
        abort_if($tenantId === null, 404);

        return DB::transaction(function () use ($data, $tenantId): PriceListVersion {
            $assignments = $this->contractCatalog->assignments($tenantId, $data);
            $header = $this->policy->normalizeHeader(Arr::only($data, PriceListVersion::HEADER_FIELDS), $tenantId);
            $list = PriceList::query()->create([...Arr::except($header, array_keys($assignments)), 'tenant_id' => $tenantId, 'is_active' => false])->refresh();

            return $this->createVersion($list, [
                ...$header,
                'is_active' => $header['is_active'] ?? true,
                'percentage_adjustment' => $data['percentage_adjustment'] ?? null,
                'revision' => $this->nextRevision($list),
            ])->load(self::VERSION_RELATIONS);
        }, 3);
    }

    public function openDraft(int $listId, ?int $expectedRevision = null): PriceListVersion
    {
        return DB::transaction(function () use ($listId, $expectedRevision): PriceListVersion {
            $list = $this->lists->lockForWrite($listId);
            if ($draft = $this->draft($list)) {
                return $draft->load(self::VERSION_RELATIONS);
            }
            $this->assertRevision((int) $list->revision, $expectedRevision);
            $now = CarbonImmutable::now('UTC');
            $source = $this->versions->effectiveAt($list, $now) ?? $list->versions()
                ->whereNotNull('published_at')->orderByDesc('activates_at')->first();
            if ($source === null) {
                $source = $list->versions()->exists() ? $list : $this->snapshotLegacy($list, $now);
            }

            $draft = $this->createVersion($list, [...$this->versionFields($source), 'revision' => $this->nextRevision($list)]);
            $this->versions->copyItems($draft, $source);

            return $draft->load(self::VERSION_RELATIONS);
        }, 3);
    }

    public function backfillLegacy(bool $apply): array
    {
        $tenantId = $this->tenantContext->id();
        abort_if($tenantId === null, 404);
        $lists = 0;
        $tiers = 0;
        foreach ($this->lists->legacyLists($tenantId)->withCount('items')->lazyById(100) as $candidate) {
            $tierCount = $apply
                ? DB::transaction(function () use ($candidate): ?int {
                    try {
                        $list = $this->lists->lockForWrite((int) $candidate->id);
                    } catch (ModelNotFoundException) {
                        return null;
                    }
                    if ($list->versions()->exists()) {
                        return null;
                    }

                    return $this->snapshotLegacy($list, CarbonImmutable::now('UTC'))->items()->count();
                }, 3)
                : (int) $candidate->items_count;

            if ($tierCount !== null) {
                $lists++;
                $tiers += $tierCount;
            }
        }

        return ['lists' => $lists, 'tiers' => $tiers];
    }

    public function updateDraft(int $listId, int $expectedRevision, array $data): int
    {
        return DB::transaction(function () use ($listId, $expectedRevision, $data): int {
            $list = $this->lists->lockForWrite($listId);
            $draft = $this->requireDraft($list, $expectedRevision);
            $this->contractCatalog->assignments((int) $list->tenant_id, $data, $draft->getAttributes());
            if (isset($data['currency_id']) && (int) $data['currency_id'] !== (int) $draft->currency_id && $draft->items()->exists()) {
                throw ValidationException::withMessages(['currency_id' => __('pricelist::app.price-lists.currency-locked')]);
            }
            if (array_key_exists('percentage_adjustment', $data) && $data['percentage_adjustment'] === null && $draft->items()->whereNull('price')->exists()) {
                throw ValidationException::withMessages(['percentage_adjustment' => __('pricelist::app.versions.included-items')]);
            }

            $draft->forceFill([
                ...$this->policy->normalizeHeader(Arr::only($data, PriceListVersion::HEADER_FIELDS), (int) $list->tenant_id, $draft),
                ...Arr::only($data, ['percentage_adjustment']),
            ]);

            return $this->saveDraft($list, $draft);
        }, 3);
    }

    public function draftItems(int $listId, int $perPage): PriceListItemPage
    {
        return DB::transaction(function () use ($listId, $perPage): PriceListItemPage {
            $draft = $this->lockDraft($listId);
            $page = $draft->items()->orderBy('variant_id')->orderBy('min_quantity')->paginate(min(100, max(1, $perPage)));
            $this->lists->attachVariantLabels($page->getCollection(), (int) $draft->tenant_id);

            return new PriceListItemPage($page, (int) $draft->revision);
        }, 3);
    }

    public function lockDraft(int $listId, ?int $expectedRevision = null): PriceListVersion
    {
        return $this->requireDraft($this->lists->lockForWrite($listId), $expectedRevision);
    }

    public function upsertItems(int $listId, int $expectedRevision, array $items): int
    {
        return $this->writeItems($listId, null, $expectedRevision, $items, 200);
    }

    public function upsertImportedItems(int $listId, int $draftId, int $expectedRevision, array $items): int
    {
        return $this->writeItems($listId, $draftId, $expectedRevision, $items, 5000);
    }

    public function deleteItem(int $listId, int $itemId, int $expectedRevision): int
    {
        return DB::transaction(function () use ($listId, $itemId, $expectedRevision): int {
            $list = $this->lists->lockForWrite($listId);
            $draft = $this->requireDraft($list, $expectedRevision);
            $draft->items()->findOrFail($itemId)->deleteOrFail();

            return $this->saveDraft($list, $draft);
        }, 3);
    }

    public function publish(int $listId, int $expectedRevision, ?DateTimeInterface $activatesAt): PriceListVersion
    {
        return DB::transaction(function () use ($listId, $expectedRevision, $activatesAt): PriceListVersion {
            $list = $this->lists->lockForWrite($listId);
            $draft = $this->requireDraft($list, $expectedRevision);

            return $this->publishVersion($list, $draft, $activatesAt, null);
        }, 3);
    }

    public function rollback(int $listId, int $sourceVersionId, int $expectedRevision): PriceListVersion
    {
        return DB::transaction(function () use ($listId, $sourceVersionId, $expectedRevision): PriceListVersion {
            $list = $this->lists->lockForWrite($listId);
            $this->assertRevision((int) $list->revision, $expectedRevision);
            $source = $list->versions()->whereNotNull('published_at')
                ->whereNull('cancelled_at')->where('activates_at', '<=', PriceListVersion::utcTimestamp(now()))->findOrFail($sourceVersionId);

            $copy = $this->createVersion($list, [...$this->versionFields($source), 'revision' => (int) $list->revision]);
            $this->versions->copyItems($copy, $source, copyAgreement: true);

            return $this->publishVersion($list, $copy, null, (int) $source->id);
        }, 3);
    }

    public function cancel(int $listId, int $versionId, int $expectedRevision): PriceListVersion
    {
        return DB::transaction(function () use ($listId, $versionId, $expectedRevision): PriceListVersion {
            $list = $this->lists->lockForWrite($listId);
            $this->assertRevision((int) $list->revision, $expectedRevision);
            $version = $list->versions()->whereNotNull('published_at')->lockForUpdate()->findOrFail($versionId);
            $now = CarbonImmutable::now('UTC');
            if ($version->cancelled_at !== null || $version->activates_at === null || $version->activates_at->lessThanOrEqualTo($now)) {
                throw ValidationException::withMessages(['version' => __('pricelist::app.versions.cannot-cancel')]);
            }
            $version->forceFill(['cancelled_at' => $now])->saveOrFail();
            $this->nextRevision($list);
            $this->audit->record('price-list.version-cancelled', $list, [
                'tenant_id' => (int) $list->tenant_id,
                'version_id' => (int) $version->id,
                'activates_at' => $version->activates_at->toISOString(),
                'cancelled_at' => $now->toISOString(),
            ], Auth::guard('tenant-api')->user());

            return $version->load(self::VERSION_RELATIONS);
        }, 3);
    }

    public function versionForPreview(int $listId, ?int $versionId, DateTimeInterface $evaluatedAt): ?PriceListVersion
    {
        $list = $this->lists->findScoped($listId);

        return $versionId === null ? $this->versions->effectiveAt($list, $evaluatedAt) : $list->versions()->findOrFail($versionId);
    }

    public function unpublishedStateForPreview(int $listId, DateTimeInterface $evaluatedAt): ?string
    {
        $list = $this->lists->findScoped($listId);
        $versions = $list->versions();
        $published = (clone $versions)->whereNotNull('published_at');

        if ((clone $published)->whereNull('cancelled_at')->where('activates_at', '>', PriceListVersion::utcTimestamp($evaluatedAt))->exists()) {
            return 'scheduled';
        }
        if ($published->exists()) {
            return 'no_live_version';
        }

        return $versions->whereNull('published_at')->exists() ? 'draft' : null;
    }

    private function writeItems(int $listId, ?int $draftId, int $expectedRevision, array $items, int $limit): int
    {
        $items = Validator::make(['items' => $items], PriceListTierWriteRules::items($limit))->validate()['items'];

        return DB::transaction(function () use ($listId, $draftId, $expectedRevision, $items): int {
            $list = $this->lists->lockForWrite($listId);
            $draft = $this->requireDraft($list, $expectedRevision);
            abort_if($draftId !== null && (int) $draft->id !== $draftId, 409, __('pricelist::app.versions.draft-changed'));
            $this->validateItems($draft, $items);
            $this->versions->upsertItems($draft, $items);

            return $this->saveDraft($list, $draft);
        }, 3);
    }

    private function validateItems(PriceListVersion $draft, array $items): void
    {
        $variantIds = array_values(array_unique(array_map('intval', array_column($items, 'variant_id'))));
        $owners = $this->lists->variantOwners((int) $draft->tenant_id, $variantIds);
        $existing = $draft->items()->whereIntegerInRaw('variant_id', $variantIds)->get(['variant_id', 'min_quantity'])
            ->groupBy('variant_id');
        $vendorEligibility = [];
        $errors = [];
        $seen = [];
        foreach ($items as $index => $item) {
            $variantId = (int) $item['variant_id'];
            $minimum = (int) $item['min_quantity'];
            $variant = $owners->get($variantId);
            $vendorId = $variant?->vendor_id;
            $key = "{$variantId}:{$minimum}";
            if ($variant === null || ($vendorId !== null && ! ($vendorEligibility[$vendorId] ??= $this->commercePolicy->canSellVendor((int) $draft->tenant_id, (int) $vendorId)))) {
                $errors["items.{$index}.variant_id"] = __('pricelist::app.price-lists.invalid-variant');
            } elseif (isset($seen[$key]) || (($item['create_only'] ?? false) && $existing->get($variantId)?->contains('min_quantity', $minimum))) {
                $errors["items.{$index}.min_quantity"] = __('pricelist::app.versions.duplicate-tier');
            } elseif ($item['price'] === null && ($vendorId !== null || $minimum !== 1 || $draft->percentage_adjustment === null)) {
                $errors["items.{$index}.price"] = __('pricelist::app.versions.percent-item');
            }
            $seen[$key] = true;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function publishVersion(PriceList $list, PriceListVersion $version, ?DateTimeInterface $activatesAt, ?int $rollbackOf): PriceListVersion
    {
        $now = CarbonImmutable::now('UTC');
        $activation = $activatesAt === null ? $now : CarbonImmutable::instance($activatesAt)->utc();
        if ($activation->lessThan($now)) {
            throw ValidationException::withMessages(['activates_at' => __('pricelist::app.versions.activation-past')]);
        }
        if ($list->versions()->whereNull('cancelled_at')->where('activates_at', PriceListVersion::utcTimestamp($activation))->exists()) {
            throw ValidationException::withMessages(['activates_at' => __('pricelist::app.versions.activation-conflict')]);
        }
        if ($version->audience_type === null) {
            throw ValidationException::withMessages(['audience_type' => __('pricelist::app.price-lists.audience-required')]);
        }
        if (! DB::table('currencies')->where('id', $version->currency_id)->where('is_active', 1)->exists()) {
            throw ValidationException::withMessages(['currency_id' => __('pricelist::app.versions.inactive-currency')]);
        }
        $version->forceFill($this->policy->normalizeHeader(Arr::only($this->versionFields($version), PriceListVersion::HEADER_FIELDS), (int) $list->tenant_id, $version));
        if ($version->is_active && $version->valid_to !== null && $version->valid_to->toDateString() < $this->policy->localDate((int) $list->tenant_id, $activation)) {
            throw ValidationException::withMessages(['valid_to' => __('pricelist::app.versions.activation-after-end')]);
        }
        if ($rollbackOf === null && $version->is_active && ! $version->items()->exists()) {
            throw ValidationException::withMessages(['items' => __('pricelist::app.versions.empty-publication')]);
        }
        $this->contractCatalog->assignments((int) $list->tenant_id, [], $version->getAttributes());
        $requiresVendorTerms = $this->agreements->freeze($list, $version, $rollbackOf !== null);
        $previous = $this->versions->effectiveAt($list, $activation);
        $version->forceFill([
            'revision' => $this->nextRevision($list),
            'activates_at' => $activation,
            'published_at' => $now,
            'vendor_terms_required' => (int) $requiresVendorTerms,
        ])->saveOrFail();

        $this->audit->record($rollbackOf === null ? 'price-list.version-published' : 'price-list.version-rolled-back', $list, [
            'tenant_id' => (int) $list->tenant_id,
            'version_id' => (int) $version->id,
            'previous_version_id' => $previous?->id,
            'rollback_of_version_id' => $rollbackOf,
            'activates_at' => $activation->toISOString(),
            'published_at' => $now->toISOString(),
            'header_changes' => $this->headerChanges($previous, $version),
            ...$this->versions->tierChanges($previous, $version),
        ], Auth::guard('tenant-api')->user());

        return $version->load(self::VERSION_RELATIONS);
    }

    private function snapshotLegacy(PriceList $list, CarbonImmutable $now): PriceListVersion
    {
        $createdAt = $list->created_at === null ? $now : CarbonImmutable::instance($list->created_at);
        $snapshot = $this->createVersion($list, [
            ...$this->versionFields($list),
            'revision' => (int) $list->revision,
            'activates_at' => $createdAt->min($now->subMicrosecond()),
            'published_at' => $now,
        ]);
        $this->versions->copyItems($snapshot, $list);

        return $snapshot;
    }

    private function createVersion(PriceList $list, array $fields): PriceListVersion
    {
        $version = new PriceListVersion;
        $version->forceFill([...$fields, 'tenant_id' => $list->tenant_id, 'price_list_id' => $list->id]);
        $version->saveOrFail();

        return $version;
    }

    private function draft(PriceList $list): ?PriceListVersion
    {
        return $list->versions()->whereNull('published_at')->lockForUpdate()->first();
    }

    private function requireDraft(PriceList $list, ?int $expectedRevision): PriceListVersion
    {
        $draft = $this->draft($list);
        abort_if($draft === null, 404);
        $this->assertRevision((int) $draft->revision, $expectedRevision);

        return $draft;
    }

    private function assertRevision(int $revision, ?int $expected): void
    {
        if ($expected !== null && $revision !== $expected) {
            throw new PriceListRevisionConflict($revision);
        }
    }

    private function nextRevision(PriceList $list): int
    {
        $list->revision = (int) $list->revision + 1;
        $list->saveOrFail();

        return $list->revision;
    }

    private function saveDraft(PriceList $list, PriceListVersion $draft): int
    {
        $draft->revision = $this->nextRevision($list);
        $draft->saveOrFail();

        return $draft->revision;
    }

    private function versionFields(PriceList|PriceListVersion $source): array
    {
        return [
            ...Arr::only($source->getAttributes(), [...PriceListVersion::HEADER_FIELDS, 'percentage_adjustment']),
            'valid_from' => $source->valid_from?->format('Y-m-d'),
            'valid_to' => $source->valid_to?->format('Y-m-d'),
        ];
    }

    private function headerChanges(?PriceListVersion $previous, PriceListVersion $current): array
    {
        $before = $previous === null ? [] : $this->versionFields($previous);
        $changes = [];
        foreach ($this->versionFields($current) as $field => $value) {
            $previousValue = $before[$field] ?? null;
            if ($previousValue !== $value) {
                $changes[$field] = ['before' => $previousValue, 'after' => $value];
            }
        }

        return $changes;
    }
}
