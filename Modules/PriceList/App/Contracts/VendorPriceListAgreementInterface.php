<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVendorProposal;
use Modules\PriceList\App\Models\PriceListVersion;

interface VendorPriceListAgreementInterface
{
    public function request(int $tenantId, int $listId, int $actorId, array $data): PriceListVendorProposal;

    public function forList(int $tenantId, int $listId, int $perPage): LengthAwarePaginator;

    public function forVendor(int $tenantId, int $vendorId, int $perPage): LengthAwarePaginator;

    public function decide(int $tenantId, int $vendorId, int $proposalId, int $actorId, bool $approve): PriceListVendorProposal;

    public function freeze(PriceList $list, PriceListVersion $version, bool $rollback): bool;

    public function preview(PriceListVersion $version, int $variantId): ?array;
}
