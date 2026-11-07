<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\DTOs\IssueGiftCardData;
use Modules\GiftCard\App\Http\Requests\Tenant\AdjustGiftCardRequest;
use Modules\GiftCard\App\Http\Requests\Tenant\IssueGiftCardRequest;
use Modules\GiftCard\App\Http\Resources\Tenant\GiftCardResource;

final class GiftCardController extends Controller
{
    use ApiResponseTrait,ResolvesTenantContext;

    public function __construct(private GiftCardServiceInterface $service) {}

    private function tenantId(): int
    {
        return $this->resolvedTenantId() ?? abort(404);
    }

    public function index(): JsonResponse
    {
        $p = $this->service->listForTenant($this->tenantId(), request()->all(), (int) request('per_page', 15));

        return $this->successResponse(['items' => GiftCardResource::collection($p->items()), 'pagination' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    public function store(IssueGiftCardRequest $r): JsonResponse
    {
        $d = $r->validated();
        $card = $this->service->issueCompensatory($this->tenantId(), new IssueGiftCardData((string) $d['amount'], (int) $d['currency_id'], $d['idempotency_key'], $d['reason'], recipientEmail: $d['recipient_email'] ?? null, recipientName: $d['recipient_name'] ?? null, giftMessage: $d['gift_message'] ?? null));

        return $this->successResponse(new GiftCardResource($card), '', 201);
    }

    public function show(string $publicId): JsonResponse
    {
        return $this->successResponse(new GiftCardResource($this->service->showForTenant($this->tenantId(), $publicId)->load('owner:id,name')));
    }

    public function suspend(string $publicId): JsonResponse
    {
        return $this->successResponse(new GiftCardResource($this->service->suspend($this->tenantId(), $publicId)));
    }

    public function cancel(string $publicId): JsonResponse
    {
        return $this->successResponse(new GiftCardResource($this->service->cancel($this->tenantId(), $publicId)));
    }

    public function adjust(AdjustGiftCardRequest $r, string $publicId): JsonResponse
    {
        $d = $r->validated();

        return $this->successResponse(new GiftCardResource($this->service->adjust($this->tenantId(), $publicId, (string) $d['amount'], $d['reason'], $d['idempotency_key'])->load('owner:id,name')));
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
