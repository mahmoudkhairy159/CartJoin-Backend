<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVendorProposal;
use Modules\PriceList\App\Models\PriceListVersion;

final class VendorPriceListAgreementRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return PriceListVendorProposal::class;
    }

    public function proposals(int $tenantId): Builder
    {
        return PriceListVendorProposal::query()->where('tenant_id', $tenantId);
    }

    public function agreementsExist(PriceList $list): bool
    {
        return $list->versions()->where('vendor_terms_required', 1)->exists();
    }

    public function storeAgreement(PriceListVersion $version, int $variantId, array $data): void
    {
        $version->items()->where('variant_id', $variantId)->update([
            'vendor_agreement' => json_encode($data, JSON_THROW_ON_ERROR),
        ]);
    }
}
