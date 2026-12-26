<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Services\BaseService;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\Contracts\PriceListItemRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListPolicyInterface;
use Modules\PriceList\App\Contracts\PriceListRepositoryInterface;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;
use Modules\PriceList\App\DTOs\PriceListItemPage;
use Modules\PriceList\App\Exceptions\PriceListRevisionConflict;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Support\PriceListItemWriteRules;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PriceListService extends BaseService implements PriceListServiceInterface
{
    private const MAX_ITEMS_PER_PAGE = 100;

    public function __construct(
        private readonly PriceListRepositoryInterface $priceListRepository,
        private readonly PriceListItemRepositoryInterface $legacyItems,
        private readonly PriceListPolicyInterface $priceListPolicy,
        private readonly TenantContextInterface $tenantContext,
        private readonly CommercePolicyInterface $commercePolicy,
        private readonly ContractCatalogInterface $contracts,
    ) {}

    protected function getRepository(): PriceListRepositoryInterface
    {
        return $this->priceListRepository;
    }

    public function createOne(array $data): Model
    {
        $tenantId = $this->tenantContext->id();
        if ($tenantId === null && Auth::guard('admin-api')->check()) {
            $tenantId = isset($data['tenant_id']) ? (int) $data['tenant_id'] : null;
        }
        if ($tenantId === null) {
            throw new AuthenticationException;
        }
        if ($this->contracts->enabled($tenantId)) {
            throw new ConflictHttpException(__('pricelist::contracts.draft_required'));
        }

        return DB::transaction(function () use ($data, $tenantId): Model {
            $data = $this->priceListPolicy->normalizeHeader($data, $tenantId);
            $data['tenant_id'] = $tenantId;

            $list = parent::createOne($data);

            return $this->priceListRepository->reload($list);
        }, 3);
    }

    public function updateOne(array $data, int $id): bool
    {
        $this->updateHeader($id, $data, isset($data['expected_revision']) ? (int) $data['expected_revision'] : null);

        return true;
    }

    public function updateHeader(int $id, array $data, ?int $expectedRevision = null): int
    {
        unset($data['tenant_id'], $data['expected_revision'], $data['revision']);

        return DB::transaction(function () use ($id, $data, $expectedRevision): int {
            $list = $this->priceListRepository->lockForWrite($id);
            $this->assertLegacyWritable($list);
            $this->assertRevision($list, $expectedRevision);

            if (isset($data['currency_id']) && (int) $data['currency_id'] !== (int) $list->currency_id
                && $this->legacyItems->hasItems($list)) {
                throw ValidationException::withMessages([
                    'currency_id' => __('pricelist::app.price-lists.currency-locked'),
                ]);
            }

            $list->fill($this->priceListPolicy->normalizeHeader($data, (int) $list->tenant_id, $list));

            return $this->saveNextRevision($list);
        }, 3);
    }

    public function deleteOne(int $id, ?int $expectedRevision = null): bool
    {
        return DB::transaction(function () use ($id, $expectedRevision): bool {
            $list = $this->priceListRepository->lockForWrite($id);
            $this->assertLegacyWritable($list);
            $this->assertRevision($list, $expectedRevision);

            return $this->priceListRepository->remove($list);
        }, 3);
    }

    public function syncItems(int $priceListId, array $items, ?int $expectedRevision = null): int
    {
        return DB::transaction(function () use ($priceListId, $items, $expectedRevision): int {
            $list = $this->priceListRepository->lockForWrite($priceListId);
            $this->assertLegacyWritable($list);
            $this->assertRevision($list, $expectedRevision);
            if ($items === []) {
                return (int) $list->revision;
            }

            Validator::make(['items' => $items], PriceListItemWriteRules::rules())->validate();
            $variantIds = array_map('intval', array_column($items, 'variant_id'));
            $existingThresholds = $this->legacyItems->thresholds($list, $variantIds);
            $this->assertValidVariants($list, $items, $existingThresholds->all());
            $timestamp = now();
            $rows = [];
            foreach ($items as $item) {
                $variantId = (int) $item['variant_id'];
                $rows[] = [
                    'price_list_id' => $list->id,
                    'variant_id' => $variantId,
                    'price' => (string) $item['price'],
                    'min_quantity' => (int) ($item['min_quantity'] ?? $existingThresholds->get($variantId) ?? 1),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }

            $this->priceListRepository->upsertItems($rows);

            return $this->saveNextRevision($list);
        }, 3);
    }

    public function assertReadable(int $id, bool $requiresDraft = false): void
    {
        abort_unless($this->priceListRepository->isReadable($id, $requiresDraft), 404);
    }

    public function findWithVariantLabels(int $id, array $with = [], array $selected = [], array $withCount = []): PriceList
    {
        /** @var PriceList $list */
        $list = $this->findOneById($id, $with, $selected, $withCount);
        if ($list->relationLoaded('items')) {
            if ($list->effectiveVersion !== null) {
                $list->setRelation('items', $this->priceListRepository->legacyVersionItems($list->effectiveVersion));
            }
            $this->priceListRepository->attachVariantLabels($list->items, (int) $list->tenant_id);
        }

        return $list;
    }

    public function getItems(int $priceListId, int $perPage = 15): PriceListItemPage
    {
        return $this->priceListRepository->itemPage($priceListId, min(self::MAX_ITEMS_PER_PAGE, max(1, $perPage)));
    }

    public function deleteItem(int $priceListId, int $itemId, ?int $expectedRevision = null): int
    {
        return DB::transaction(function () use ($priceListId, $itemId, $expectedRevision): int {
            $list = $this->priceListRepository->lockForWrite($priceListId);
            $this->assertLegacyWritable($list);
            $this->assertRevision($list, $expectedRevision);
            $this->legacyItems->remove($list, $itemId);

            return $this->saveNextRevision($list);
        }, 3);
    }

    private function assertRevision(PriceList $list, ?int $expectedRevision): void
    {
        if ($expectedRevision !== null && $expectedRevision !== (int) $list->revision) {
            throw new PriceListRevisionConflict((int) $list->revision);
        }
    }

    private function assertLegacyWritable(PriceList $list): void
    {
        if ($this->priceListRepository->hasVersions($list) || $this->contracts->enabled((int) $list->tenant_id)) {
            throw new ConflictHttpException(__('pricelist::app.versions.legacy-writer'));
        }
    }

    private function saveNextRevision(PriceList $list): int
    {
        $revision = (int) $list->revision + 1;
        $list->revision = $revision;
        $this->priceListRepository->persist($list);

        return $revision;
    }

    private function assertValidVariants(PriceList $list, array $items, array $existingThresholds): void
    {
        $tenantId = (int) $list->tenant_id;
        $variants = $this->priceListRepository->variantOwners($tenantId, array_column($items, 'variant_id'));
        $vendorEligibility = [];
        $errors = [];
        foreach ($items as $index => $item) {
            $variantId = (int) $item['variant_id'];
            $variant = $variants->get($variantId);
            $vendorId = $variant?->vendor_id;
            $eligible = $variant !== null && ($vendorId === null
                || ($vendorEligibility[$vendorId] ??= $this->commercePolicy->canSellVendor($tenantId, (int) $vendorId)));
            $key = "items.{$index}.variant_id";
            if (! $eligible) {
                $errors[$key] = __('pricelist::app.price-lists.invalid-variant');
            } elseif ((bool) ($item['create_only'] ?? false) && array_key_exists($variantId, $existingThresholds)) {
                $errors[$key] = __('pricelist::app.price-lists.duplicate-variant');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
