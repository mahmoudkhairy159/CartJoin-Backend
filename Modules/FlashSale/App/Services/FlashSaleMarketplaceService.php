<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleRepositoryInterface;
use Modules\FlashSale\App\Enums\FlashSaleProposalStatus as Status;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProposal;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;

final class FlashSaleMarketplaceService implements FlashSaleMarketplaceInterface
{
    public function __construct(
        private readonly FlashSaleRepositoryInterface $sales,

        private FlashSaleMarketplaceRepositoryInterface $repository,
        private FlashSaleProductServiceInterface $enrollments,
        private FlashSaleCampaignReport $reports,
        private FeatureReleaseServiceInterface $releases,
    ) {}

    public function vendorCampaigns(int $tenantId, int $vendorId, int $perPage): LengthAwarePaginator
    {
        $history = $this->repository->proposals($tenantId, vendorId: $vendorId)->select('flash_sale_id');
        $buyerReleaseAvailable = $this->releases->allows($tenantId);

        return $this->sales->inTenant($tenantId)->with('translations')
            ->where(function (Builder $campaign) use ($history): void {
                $campaign->whereIn('id', $history)->orWhere(function (Builder $open): void {
                    $open->where('accepts_vendor_proposals', 1)->whereNull('archived_at')
                        ->whereNotNull('starts_at')->where('ends_at', '>', now())->whereColumn('ends_at', '>', 'starts_at')
                        ->whereIn('status', [FlashSaleStatus::DRAFT->value, FlashSaleStatus::ACTIVE->value]);
                });
            })->orderByDesc('id')->paginate(ApiPagination::limit($perPage))->through(fn (FlashSale $sale) => [
                'id' => (int) $sale->id,
                'name' => $sale->name,
                'starts_at' => $sale->starts_at?->toIso8601String(),
                'ends_at' => $sale->ends_at?->toIso8601String(),
                'phase' => $sale->phase(),
                'accepts_vendor_proposals' => $this->acceptsProposals($sale),
                'buyer_release_available' => $buyerReleaseAvailable,
            ]);
    }

    public function proposals(int $tenantId, int $campaignId, ?int $vendorId, int $perPage): LengthAwarePaginator
    {
        $this->assertCampaignVisible($tenantId, $campaignId, $vendorId);

        return $this->repository->proposals($tenantId, $campaignId, $vendorId)->orderByDesc('id')->paginate(ApiPagination::limit($perPage));
    }

    public function submit(int $tenantId, int $campaignId, int $vendorId, int $actorId, array $terms): FlashSaleProposal
    {
        return DB::transaction(function () use ($tenantId, $campaignId, $vendorId, $actorId, $terms): FlashSaleProposal {
            $this->repository->lockTenant($tenantId);
            abort_unless($this->repository->approvedLink($tenantId, $vendorId), 404);
            $campaign = $this->repository->campaigns($tenantId)->lockForUpdate()->findOrFail($campaignId);
            abort_unless($this->acceptsProposals($campaign), 404);

            $variant = $this->repository->vendorVariant($tenantId, $vendorId, (int) $terms['variant_id']);
            abort_unless($variant, 404);
            if (bccomp((string) $terms['sale_price'], (string) $variant->price, 2) >= 0
                || bccomp(bcsub((string) $variant->price, (string) $terms['sale_price'], 2), (string) $terms['max_markdown_per_unit'], 2) > 0) {
                throw ValidationException::withMessages(['sale_price' => __('flashsale::marketplace.invalid_markdown')]);
            }

            $sameVariant = $this->repository->proposals($tenantId, $campaignId, $vendorId)->where('variant_id', $terms['variant_id']);
            $pending = (clone $sameVariant)->where('status', Status::PENDING)->first();
            $current = (clone $sameVariant)->where('status', Status::APPROVED)->first();
            $approvedId = $current?->id;
            if ($pending && $this->sameTerms($pending, $terms)) {
                return $pending;
            }

            $predecessor = $pending ?? $current;
            if ($predecessor && (int) ($terms['replaces_proposal_id'] ?? 0) !== (int) $predecessor->id) {
                throw ValidationException::withMessages(['revision' => __('flashsale::marketplace.stale_revision')]);
            }
            if (! $predecessor && isset($terms['replaces_proposal_id'])) {
                abort(404);
            }
            if ($pending) {
                $this->repository->updateProposal($pending, ['status' => Status::SUPERSEDED]);
            }

            return $this->repository->submitProposal([
                'tenant_id' => $tenantId,
                'flash_sale_id' => $campaignId,
                'vendor_id' => $vendorId,
                'variant_id' => $terms['variant_id'],
                'sale_price' => $terms['sale_price'],
                'stock_limit' => $terms['stock_limit'],
                'per_buyer_limit' => $terms['per_buyer_limit'] ?? null,
                'max_markdown_per_unit' => $terms['max_markdown_per_unit'],
                'allow_stacking' => (int) $terms['allow_stacking'],
                'status' => Status::PENDING,
                'revision' => (int) ((clone $sameVariant)->max('revision') ?? 0) + 1,
                'submitted_by' => $actorId,
                'replaces_proposal_id' => $approvedId ?? $pending?->id,
            ]);
        }, 3);
    }

    public function withdraw(int $tenantId, int $campaignId, int $vendorId, int $proposalId): FlashSaleProposal
    {
        return DB::transaction(function () use ($tenantId, $campaignId, $vendorId, $proposalId): FlashSaleProposal {
            $this->repository->lockTenant($tenantId);
            abort_unless($this->repository->approvedLink($tenantId, $vendorId), 404);
            $proposal = $this->repository->proposals($tenantId, $campaignId, $vendorId)->lockForUpdate()->findOrFail($proposalId);
            if ($proposal->status === Status::WITHDRAWN) {
                return $proposal;
            }
            abort_unless(in_array($proposal->status, [Status::PENDING, Status::APPROVED], true), 422);
            if ($proposal->status === Status::APPROVED) {
                $sale = $this->repository->campaigns($tenantId)->lockForUpdate()->find($campaignId);
                if ($sale) {
                    $this->enrollments->withdrawApprovedVendorProduct($sale, (int) $proposal->variant_id, $vendorId);
                }
            }
            $this->repository->updateProposal($proposal, ['status' => Status::WITHDRAWN]);

            return $proposal;
        }, 3);
    }

    public function decide(int $tenantId, int $campaignId, int $proposalId, int $reviewerId, int $revision, bool $approve, ?string $reason): FlashSaleProposal
    {
        return DB::transaction(function () use ($tenantId, $campaignId, $proposalId, $reviewerId, $revision, $approve, $reason): FlashSaleProposal {
            $this->repository->lockTenant($tenantId);
            $sale = $this->repository->campaigns($tenantId)->lockForUpdate()->findOrFail($campaignId);
            $proposal = $this->repository->proposals($tenantId, $campaignId)->lockForUpdate()->findOrFail($proposalId);
            $decision = $approve ? Status::APPROVED : Status::REJECTED;
            if ((int) $proposal->revision === $revision && $proposal->status === $decision) {
                return $proposal;
            }
            if ((int) $proposal->revision !== $revision || $proposal->status !== Status::PENDING) {
                throw ValidationException::withMessages(['revision' => __('flashsale::marketplace.stale_revision')]);
            }

            $approvedId = null;
            if ($approve) {
                abort_unless($this->acceptsProposals($sale) && $this->repository->approvedLink($tenantId, (int) $proposal->vendor_id), 404);
                $prior = $this->repository->proposals($tenantId, $campaignId, (int) $proposal->vendor_id)
                    ->where('variant_id', $proposal->variant_id)->where('status', Status::APPROVED)->first();
                if ($prior && (int) $prior->id !== (int) $proposal->replaces_proposal_id) {
                    throw ValidationException::withMessages(['revision' => __('flashsale::marketplace.stale_revision')]);
                }
                $enrollment = $this->enrollments->addApprovedVendorProduct($sale, [
                    'variant_id' => $proposal->variant_id,
                    'sale_price' => $proposal->sale_price,
                    'stock_limit' => $proposal->stock_limit,
                    'per_buyer_limit' => $proposal->per_buyer_limit,
                    'max_markdown_per_unit' => $proposal->max_markdown_per_unit,
                    'allow_stacking' => $proposal->allow_stacking,
                    'vendor_proposal_id' => $proposal->id,
                    'existing_enrollment_id' => $prior?->approved_enrollment_id,
                    'is_active' => 1,
                ], (int) $proposal->vendor_id);
                $approvedId = $enrollment->id;
                if ($prior !== null) {
                    $this->repository->updateProposal($prior, ['status' => Status::SUPERSEDED]);
                }
            }
            $this->repository->updateProposal($proposal, [
                'status' => $decision, 'reviewed_by' => $reviewerId, 'reviewed_at' => now(),
                'approved_enrollment_id' => $approvedId, 'reason' => $reason,
            ]);

            return $proposal;
        }, 3);
    }

    public function report(int $tenantId, int $campaignId, ?int $vendorId): array
    {
        $this->assertCampaignVisible($tenantId, $campaignId, $vendorId);

        return $this->reports->forCampaign($tenantId, $campaignId, $vendorId);
    }

    public function assertCampaignVisible(int $tenantId, int $campaignId, ?int $vendorId): void
    {
        $campaign = $this->sales->inTenant($tenantId)->findOrFail($campaignId);
        if ($vendorId !== null && ! $this->acceptsProposals($campaign)) {
            abort_unless($this->repository->proposals($tenantId, $campaignId, $vendorId)->exists(), 404);
        }
    }

    private function acceptsProposals(FlashSale $campaign): bool
    {
        return $campaign->archived_at === null && $campaign->starts_at !== null && $campaign->ends_at !== null
            && (bool) $campaign->accepts_vendor_proposals && $campaign->ends_at->isFuture() && $campaign->ends_at > $campaign->starts_at
            && in_array($campaign->status, [FlashSaleStatus::DRAFT, FlashSaleStatus::ACTIVE], true);
    }

    private function sameTerms(FlashSaleProposal $pending, array $terms): bool
    {
        return bccomp($pending->sale_price, (string) $terms['sale_price'], 2) === 0
            && bccomp($pending->max_markdown_per_unit, (string) $terms['max_markdown_per_unit'], 2) === 0
            && (int) $pending->stock_limit === (int) $terms['stock_limit']
            && (int) $pending->per_buyer_limit === (int) ($terms['per_buyer_limit'] ?? 0)
            && $pending->allow_stacking === (bool) $terms['allow_stacking'];
    }
}
