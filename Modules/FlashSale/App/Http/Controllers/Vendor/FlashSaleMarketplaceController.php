<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceInterface;
use Modules\FlashSale\App\Http\Requests\Vendor\ListCampaignsRequest;
use Modules\FlashSale\App\Http\Requests\Marketplace\SubmitFlashSaleProposalRequest;
use Modules\FlashSale\App\resources\Marketplace\FlashSaleProposalResource;

final class FlashSaleMarketplaceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private FlashSaleMarketplaceInterface $marketplace, private TenantContextInterface $context)
    {
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:flash-sales.show')->only(['index', 'proposals', 'report']);
        $this->middleware('vendorPermission:flash-sales.propose')->only(['store', 'withdraw']);
    }

    public function index(ListCampaignsRequest $request): JsonResponse
    {
        $campaigns = $this->marketplace->vendorCampaigns($this->tenantId(), $this->vendorId(), $request->pageSize());

        return $this->successResponse($campaigns)->header('Cache-Control', 'private, no-store');
    }

    public function proposals(ListCampaignsRequest $request, int $id): JsonResponse
    {
        $page = $this->marketplace->proposals($this->tenantId(), $id, $this->vendorId(), $request->pageSize());

        return $this->successResponse($page->through(fn ($proposal) => new FlashSaleProposalResource($proposal)));
    }

    public function store(SubmitFlashSaleProposalRequest $request, int $id): JsonResponse
    {
        $proposal = $this->marketplace->submit($this->tenantId(), $id, $this->vendorId(), (int) auth('vendor-api')->id(), $request->validated());

        return $this->successResponse(new FlashSaleProposalResource($proposal), statusCode: $proposal->wasRecentlyCreated ? 201 : 200);
    }

    public function withdraw(int $id, int $proposalId): JsonResponse
    {
        $proposal = $this->marketplace->withdraw($this->tenantId(), $id, $this->vendorId(), $proposalId);

        return $this->successResponse(new FlashSaleProposalResource($proposal));
    }

    public function report(int $id): JsonResponse
    {
        return $this->successResponse($this->marketplace->report($this->tenantId(), $id, $this->vendorId()));
    }

    private function tenantId(): int
    {
        return $this->context->id() ?? abort(404);
    }

    private function vendorId(): int
    {
        return (int) auth('vendor-api')->user()->vendor_id;
    }
}
