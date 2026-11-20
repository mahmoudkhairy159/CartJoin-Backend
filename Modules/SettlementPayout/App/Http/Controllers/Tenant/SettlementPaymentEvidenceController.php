<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\SettlementPayout\App\Contracts\SettlementPaymentEvidenceServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementPaymentEvidence\ListSettlementPaymentEvidenceRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementPaymentEvidence\ReviewSettlementPaymentEvidenceRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\SettlementPaymentEvidence\StoreSettlementPaymentEvidenceRequest;
use Modules\SettlementPayout\App\Http\Resources\Tenant\SettlementPaymentEvidenceResource;

final readonly class SettlementPaymentEvidenceController
{
    use ApiResponseTrait;

    public function __construct(private SettlementPaymentEvidenceServiceInterface $service, private TenantContextInterface $context) {}

    public function index(ListSettlementPaymentEvidenceRequest $request): JsonResponse
    {
        $page = $this->service->list($this->tenantId(), $request->validated());

        return $this->successResponse([
            'items' => SettlementPaymentEvidenceResource::collection($page->items()),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    public function store(StoreSettlementPaymentEvidenceRequest $request): JsonResponse
    {
        $entry = $this->service->submit($this->tenantId(), (int) $request->user('tenant-api')->getAuthIdentifier(), $request->validated());

        return $this->successResponse(new SettlementPaymentEvidenceResource($entry), statusCode: $entry->wasRecentlyCreated ? 201 : 200);
    }

    public function review(ReviewSettlementPaymentEvidenceRequest $request, int $entry): JsonResponse
    {
        return $this->successResponse(new SettlementPaymentEvidenceResource($this->service->review($this->tenantId(),
            (int) $request->user('tenant-api')->getAuthIdentifier(), $entry, $request->boolean('approved'), $request->validated('note'))));
    }

    private function tenantId(): int
    {
        $tenantId = $this->context->id();
        abort_if($tenantId === null, 404);

        return $tenantId;
    }
}
