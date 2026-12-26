<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\FlashSale\App\Models\FlashSaleProposal;
use Modules\Product\App\Models\ProductVariant;

interface FlashSaleMarketplaceRepositoryInterface
{
    public function campaigns(int $tenantId): Builder;

    public function proposals(int $tenantId, ?int $campaignId = null, ?int $vendorId = null): Builder;

    public function noticeCampaigns(DateTimeInterface $at, ?int $tenantId = null): Builder;

    public function lockTenant(int $tenantId): void;

    public function approvedLink(int $tenantId, int $vendorId): bool;

    public function vendorVariant(int $tenantId, int $vendorId, int $variantId): ?ProductVariant;

    public function submitProposal(array $attributes): FlashSaleProposal;

    public function updateProposal(FlashSaleProposal $proposal, array $changes): void;
}
