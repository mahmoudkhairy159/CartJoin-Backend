<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceInterface;
use Modules\FlashSale\App\Http\Requests\Tenant\ListProposalsRequest;
use Modules\FlashSale\App\Http\Requests\Marketplace\DecideFlashSaleProposalRequest;
use Modules\FlashSale\App\resources\Marketplace\FlashSaleProposalResource;

final class FlashSaleMarketplaceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private FlashSaleMarketplaceInterface $marketplace, private TenantContextInterface $context)
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:flash-sales.show')->only('proposals');
        $this->middleware('tenantPermission:flash-sales.approve-proposals')->only(['approve', 'reject']);
        $this->middleware('tenantPermission:reports.show')->only('report');
    }

    public function proposals(ListProposalsRequest $request, int $id): JsonResponse
    {
        $page = $this->marketplace->proposals($this->tenantId(), $id, null, $request->pageSize());

        return $this->successResponse($page->through(fn ($proposal) => new FlashSaleProposalResource($proposal)));
    }

    public function approve(DecideFlashSaleProposalRequest $request, int $id, int $proposalId): JsonResponse
    {
        return $this->decide($request, $id, $proposalId, true);
    }

    public function reject(DecideFlashSaleProposalRequest $request, int $id, int $proposalId): JsonResponse
    {
        return $this->decide($request, $id, $proposalId, false);
    }

    public function report(int $id): JsonResponse
    {
        return $this->successResponse($this->marketplace->report($this->tenantId(), $id, null));
    }

    private function decide(DecideFlashSaleProposalRequest $request, int $id, int $proposalId, bool $approve): JsonResponse
    {
        $proposal = $this->marketplace->decide($this->tenantId(), $id, $proposalId, (int) auth('tenant-api')->id(),
            (int) $request->validated('revision'), $approve, $request->validated('reason'));

        return $this->successResponse(new FlashSaleProposalResource($proposal));
    }

    private function tenantId(): int
    {
        return $this->context->id() ?? abort(404);
    }
}
