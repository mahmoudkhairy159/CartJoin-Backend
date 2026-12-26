<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardStaffServiceInterface;
use Modules\GiftCard\App\Http\Requests\Tenant\AdjustGiftCardRequest;
use Modules\GiftCard\App\Http\Requests\Tenant\GiftCardPageRequest;
use Modules\GiftCard\App\Http\Requests\Tenant\GiftCardReasonRequest;
use Modules\GiftCard\App\Http\Requests\Tenant\IssueGiftCardRequest;
use Modules\GiftCard\App\Http\Requests\Tenant\ListGiftCardsRequest;
use Modules\GiftCard\App\Http\Resources\Tenant\GiftCardResource;
use Modules\GiftCard\App\Http\Resources\Tenant\GiftCardStaffApprovalResource;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardStaffApproval;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class GiftCardController extends Controller
{
    use ApiResponseTrait,ResolvesTenantContext;

    public function __construct(private GiftCardServiceInterface $service, private GiftCardStaffServiceInterface $staff) {}

    private function tenantId(): int
    {
        return $this->resolvedTenantId() ?? abort(404);
    }

    public function index(ListGiftCardsRequest $request): JsonResponse
    {
        $p = $this->service->listForTenant($this->tenantId(), $request->filters(), (int) $request->validated('per_page', 15));

        return $this->successResponse(['items' => GiftCardResource::collection($p->items()), 'pagination' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    public function store(IssueGiftCardRequest $r): JsonResponse
    {
        return $this->staffResult($this->staff->issue($this->tenantId(), $r->validated(), $this->actor()), 201);
    }

    public function show(string $publicId): JsonResponse
    {
        return $this->successResponse(new GiftCardResource($this->service->showForTenant($this->tenantId(), $publicId)));
    }

    public function suspend(GiftCardReasonRequest $request, string $publicId): JsonResponse
    {
        return $this->staffResult($this->service->suspend($this->tenantId(), $publicId, $this->actor(), $request->validated('reason')));
    }

    public function resume(GiftCardReasonRequest $request, string $publicId): JsonResponse
    {
        return $this->staffResult($this->service->resume($this->tenantId(), $publicId, $this->actor(), $request->validated('reason')));
    }

    public function cancel(GiftCardReasonRequest $request, string $publicId): JsonResponse
    {
        return $this->staffResult($this->staff->cancel($this->tenantId(), $publicId, $request->validated('reason'), $this->actor()));
    }

    public function adjust(AdjustGiftCardRequest $r, string $publicId): JsonResponse
    {
        return $this->staffResult($this->staff->adjust($this->tenantId(), $publicId, $r->validated(), $this->actor()));
    }

    public function approvals(GiftCardPageRequest $request): JsonResponse
    {
        $actor = $this->actor();
        $page = $this->staff->approvals($this->tenantId(), (int) $actor->id, $actor->hasPermission('gift-cards.approve'), (int) $request->validated('per_page', 15));

        return $this->successResponse([
            'items' => GiftCardStaffApprovalResource::collection($page->items()),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function approve(GiftCardReasonRequest $request, string $publicId): JsonResponse
    {
        return $this->successResponse(new GiftCardStaffApprovalResource($this->staff->review(
            $this->tenantId(), $publicId, true, $request->validated('reason'), $this->actor(),
        )));
    }

    public function reject(GiftCardReasonRequest $request, string $publicId): JsonResponse
    {
        return $this->successResponse(new GiftCardStaffApprovalResource($this->staff->review(
            $this->tenantId(), $publicId, false, $request->validated('reason'), $this->actor(),
        )));
    }

    private function staffResult(GiftCard|GiftCardStaffApproval $result, int $status = 200): JsonResponse
    {
        if ($result instanceof GiftCardStaffApproval) {
            return $this->successResponse(['approval_required' => true, 'approval' => new GiftCardStaffApprovalResource($result)],
                __('giftcard::staff.approval_required'), 202);
        }

        return $this->successResponse(new GiftCardResource($this->service->staffResultForTenant($this->tenantId(), $result)), '', $status);
    }

    private function actor(): TenantAdmin
    {
        return auth('tenant-api')->user();
    }

    public function liability(): JsonResponse
    {
        return $this->successResponse($this->service->liability($this->tenantId()));
    }

    public function export(): JsonResponse
    {
        return $this->successResponse(['export_id' => $this->service->requestExport($this->tenantId(), (int) auth('tenant-api')->id())], '', 202);
    }
}
