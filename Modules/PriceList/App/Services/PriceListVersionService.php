<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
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
use Modules\PriceList\App\Contracts\PriceListPolicyInterface;
use Modules\PriceList\App\Contracts\PriceListRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListVersionRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListVersionServiceInterface;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementInterface;
use Modules\PriceList\App\DTOs\PriceListItemPage;
use Modules\PriceList\App\Exceptions\PriceListRevisionConflict;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;
use Modules\PriceList\App\Support\PriceListTierWriteRules;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;

final class PriceListVersionService implements PriceListVersionServiceInterface
{
    public function __construct(
        private readonly PriceListRepositoryInterface $lists,
        private readonly PriceListVersionRepositoryInterface $versions,
        private readonly PriceListPolicyInterface $policy,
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

        return [
            'list_revision' => (int) $list->revision,
            'tenant_timezone' => $this->policy->timezoneName((int) $list->tenant_id),
            'active_version_id' => $this->versions->effectiveAt($list, $now)?->id,
            ...$this->versions->history($list, $perPage),
        ];
    }

    public function options(int $listId, int $perPage, string $search): LengthAwarePaginator
    {
        $list = $this->lists->findScoped($listId);
        $id = $search === '' ? null : (int) filter_var(ltrim($search, '#'), FILTER_VALIDATE_INT);

        return $this->versions->options($list, $id, $perPage)
            ->through(fn (PriceListVersion $version): array => ['id' => $version->id, 'name' => '#'.$version->id]);
    }

    public function createDraft(array $data): PriceListVersion
    {
        $tenantId = $this->tenantContext->id();
        abort_if($tenantId === null, 404);

        return DB::transaction(function () use ($data, $tenantId): PriceListVersion {
            $assignments = $this->contractCatalog->assignments($tenantId, $data);
            $header = $this->policy->normalizeHeader(Arr::only($data, PriceListVersion::HEADER_FIELDS), $tenantId);
            $list = $this->lists->newDraftList($tenantId, Arr::except($header, array_keys($assignments)));

            $draft = $this->versions->createVersion($list, [
                ...$header,
                'is_active' => $header['is_active'] ?? true,
                'percentage_adjustment' => $data['percentage_adjustment'] ?? null,
                'revision' => $this->nextRevision($list),
            ]);

            return $this->versions->withHeader($draft);
        }, 3);
    }

    public function openDraft(int $listId, ?int $expectedRevision = null): PriceListVersion
    {
        return DB::transaction(function () use ($listId, $expectedRevision): PriceListVersion {
            $list = $this->lists->lockForWrite($listId);
            if ($draft = $this->versions->lockDraft($list)) {
                return $this->versions->withHeader($draft);
            }
            $this->assertRevision((int) $list->revision, $expectedRevision);
            $now = CarbonImmutable::now('UTC');
            $source = $this->versions->effectiveAt($list, $now) ?? $this->versions->lastPublished($list);
            if ($source === null) {
                $source = $this->lists->hasVersions($list) ? $list : $this->snapshotLegacy($list, $now);
            }

            $draft = $this->versions->createVersion($list, [...$this->versionFields($source), 'revision' => $this->nextRevision($list)]);
            $this->versions->copyItems($draft, $source);

            return $this->versions->withHeader($draft);
        }, 3);
    }

    public function backfillLegacy(bool $apply): array
    {
        $tenantId = $this->tenantContext->id();
        abort_if($tenantId === null, 404);
        $lists = 0;
        $tiers = 0;
        foreach ($this->lists->legacyLists($tenantId) as $candidate) {
            $tierCount = $apply
                ? DB::transaction(function () use ($candidate): ?int {
                    try {
                        $list = $this->lists->lockForWrite((int) $candidate->id);
                    } catch (ModelNotFoundException) {
                        return null;
                    }
                    if ($this->lists->hasVersions($list)) {
                        return null;
                    }

                    return $this->versions->tierCount($this->snapshotLegacy($list, CarbonImmutable::now('UTC')));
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
            if (isset($data['currency_id']) && (int) $data['currency_id'] !== (int) $draft->currency_id && $this->versions->hasTiers($draft)) {
                throw ValidationException::withMessages(['currency_id' => __('pricelist::app.price-lists.currency-locked')]);
            }
            if (array_key_exists('percentage_adjustment', $data) && $data['percentage_adjustment'] === null && $this->versions->hasTiers($draft, percentageOnly: true)) {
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
            $page = $this->versions->tiers($draft, $perPage);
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
            $this->versions->removeTier($draft, $itemId);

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
            $source = $this->versions->rollbackSource($list, $sourceVersionId);

            $copy = $this->versions->createVersion($list, [...$this->versionFields($source), 'revision' => (int) $list->revision]);
            $this->versions->copyItems($copy, $source, copyAgreement: true);

            return $this->publishVersion($list, $copy, null, (int) $source->id);
        }, 3);
    }

    public function cancel(int $listId, int $versionId, int $expectedRevision): PriceListVersion
    {
        return DB::transaction(function () use ($listId, $versionId, $expectedRevision): PriceListVersion {
            $list = $this->lists->lockForWrite($listId);
            $this->assertRevision((int) $list->revision, $expectedRevision);
            $version = $this->versions->lockPublished($list, $versionId);
            $now = CarbonImmutable::now('UTC');
            if ($version->cancelled_at !== null || $version->activates_at === null || $version->activates_at->lessThanOrEqualTo($now)) {
                throw ValidationException::withMessages(['version' => __('pricelist::app.versions.cannot-cancel')]);
            }
            $version->forceFill(['cancelled_at' => $now]);
            $this->versions->persist($version);
            $this->nextRevision($list);
            $this->audit->record('price-list.version-cancelled', $list, [
                'tenant_id' => (int) $list->tenant_id,
                'version_id' => (int) $version->id,
                'activates_at' => $version->activates_at->toISOString(),
                'cancelled_at' => $now->toISOString(),
            ], Auth::guard('tenant-api')->user());

            return $this->versions->withHeader($version);
        }, 3);
    }

    public function versionForPreview(int $listId, ?int $versionId, DateTimeInterface $evaluatedAt): ?PriceListVersion
    {
        $list = $this->lists->findScoped($listId);

        return $versionId === null ? $this->versions->effectiveAt($list, $evaluatedAt) : $this->versions->previewVersion($list, $versionId);
    }

    public function unpublishedStateForPreview(int $listId, DateTimeInterface $evaluatedAt): ?string
    {
        $list = $this->lists->findScoped($listId);
        if ($this->versions->hasSchedule($list, $evaluatedAt)) {
            return 'scheduled';
        }
        if ($this->versions->lastPublished($list) !== null) {
            return 'no_live_version';
        }

        return $this->versions->hasDraft($list) ? 'draft' : null;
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
        $existing = $this->versions->thresholds($draft, $variantIds);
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
        if ($this->versions->conflicts($list, $activation)) {
            throw ValidationException::withMessages(['activates_at' => __('pricelist::app.versions.activation-conflict')]);
        }
        if ($version->audience_type === null) {
            throw ValidationException::withMessages(['audience_type' => __('pricelist::app.price-lists.audience-required')]);
        }
        if (! $this->versions->activeCurrency((int) $version->currency_id)) {
            throw ValidationException::withMessages(['currency_id' => __('pricelist::app.versions.inactive-currency')]);
        }
        $version->forceFill($this->policy->normalizeHeader(Arr::only($this->versionFields($version), PriceListVersion::HEADER_FIELDS), (int) $list->tenant_id, $version));
        if ($version->is_active && $version->valid_to !== null && $version->valid_to->toDateString() < $this->policy->localDate((int) $list->tenant_id, $activation)) {
            throw ValidationException::withMessages(['valid_to' => __('pricelist::app.versions.activation-after-end')]);
        }
        if ($rollbackOf === null && $version->is_active && ! $this->versions->hasTiers($version)) {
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
        ]);
        $this->versions->persist($version);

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

        return $this->versions->withHeader($version);
    }

    private function snapshotLegacy(PriceList $list, CarbonImmutable $now): PriceListVersion
    {
        $createdAt = $list->created_at === null ? $now : CarbonImmutable::instance($list->created_at);
        $snapshot = $this->versions->createVersion($list, [
            ...$this->versionFields($list),
            'revision' => (int) $list->revision,
            'activates_at' => $createdAt->min($now->subMicrosecond()),
            'published_at' => $now,
        ]);
        $this->versions->copyItems($snapshot, $list);

        return $snapshot;
    }

    private function requireDraft(PriceList $list, ?int $expectedRevision): PriceListVersion
    {
        $draft = $this->versions->lockDraft($list);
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
        $this->lists->persist($list);

        return $list->revision;
    }

    private function saveDraft(PriceList $list, PriceListVersion $draft): int
    {
        $draft->revision = $this->nextRevision($list);
        $this->versions->persist($draft);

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

    public function minimumQuantityForPreview(PriceList|PriceListVersion $header, int $variantId, ?int $vendorId): ?int
    {
        $requirePrice = $header instanceof PriceList || $vendorId !== null || $header->percentage_adjustment === null;

        return $this->versions->minimumQuantity($header, $variantId, $requirePrice);
    }
}
