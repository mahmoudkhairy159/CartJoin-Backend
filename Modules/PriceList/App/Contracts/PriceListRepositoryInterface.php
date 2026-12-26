<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\PriceList\App\DTOs\PriceListItemPage;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;

interface PriceListRepositoryInterface extends CrudRepositoryInterface
{
    public function lockForWrite(int $id): PriceList;

    public function findScoped(int $id): PriceList;

    public function isReadable(int $id, bool $requiresDraft): bool;

    public function legacyLists(int $tenantId): LazyCollection;

    public function itemPage(int $id, int $perPage): PriceListItemPage;

    public function variantOwners(int $tenantId, array $variantIds): Collection;

    public function upsertItems(array $items): void;

    public function attachVariantLabels(iterable $items, int $tenantId): void;

    public function tenantTimezone(int $tenantId): ?string;

    public function hasVersions(PriceList $list): bool;

    public function persist(PriceList $list): void;

    public function remove(PriceList $list): bool;

    public function legacyVersionItems(PriceListVersion $version): Collection;

    public function newDraftList(int $tenantId, array $header): PriceList;

    public function reload(PriceList $list): PriceList;
}
