<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\FlashSale\App\Models\FlashSaleProposal;

interface FlashSaleMarketplaceInterface
{
    public function vendorCampaigns(int $tenantId, int $vendorId, int $perPage): LengthAwarePaginator;

    public function assertCampaignVisible(int $tenantId, int $campaignId, ?int $vendorId): void;

    public function proposals(int $tenantId, int $campaignId, ?int $vendorId, int $perPage): LengthAwarePaginator;

    public function submit(int $tenantId, int $campaignId, int $vendorId, int $actorId, array $terms): FlashSaleProposal;

    public function withdraw(int $tenantId, int $campaignId, int $vendorId, int $proposalId): FlashSaleProposal;

    public function decide(int $tenantId, int $campaignId, int $proposalId, int $reviewerId, int $revision, bool $approve, ?string $reason): FlashSaleProposal;

    public function report(int $tenantId, int $campaignId, ?int $vendorId): array;
}
