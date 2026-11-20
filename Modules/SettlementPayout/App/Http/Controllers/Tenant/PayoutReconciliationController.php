<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Modules\SettlementPayout\App\Contracts\PayoutReconciliationServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Tenant\PayoutReconciliation\AcknowledgePayoutReconciliationRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\PayoutReconciliation\ImportPayoutReconciliationRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\PayoutReconciliation\ListPayoutReconciliationEntriesRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\PayoutReconciliation\ListPayoutReconciliationImportsRequest;
use Modules\SettlementPayout\App\Http\Requests\Tenant\PayoutReconciliation\ListUnreconciledPayoutsRequest;
use Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation\PayoutReconciliationCollection;
use Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation\PayoutReconciliationEntryResource;
use Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation\PayoutReconciliationImportResource;
use Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation\PayoutReconciliationReviewResource;
use Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation\PayoutReturnPostingResource;

final readonly class PayoutReconciliationController
{
    use ApiResponseTrait;

    public function __construct(
        private PayoutReconciliationServiceInterface $reconciliation,
        private TenantContextInterface $context,
    ) {}

    public function import(ImportPayoutReconciliationRequest $request): JsonResponse
    {
        $import = $this->reconciliation->import($this->tenantId(), (int) $request->user('tenant-api')->getAuthIdentifier(), $request->validated());

        return $this->successResponse(new PayoutReconciliationImportResource($import),
            __('settlementpayout::app.reconciliation.import-accepted'), 202);
    }

    public function showImport(int $import): JsonResponse
    {
        return $this->successResponse(new PayoutReconciliationImportResource($this->reconciliation->findImport($this->tenantId(), $import)));
    }

    public function listImports(ListPayoutReconciliationImportsRequest $request): JsonResponse
    {
        $page = $this->reconciliation->listImports($this->tenantId(), $request->validated());

        return $this->paginatedResponse($page, PayoutReconciliationImportResource::collection($page->items()));
    }

    public function retryImport(int $import): JsonResponse
    {
        return $this->successResponse(new PayoutReconciliationImportResource($this->reconciliation->retryImport($this->tenantId(), $import)),
            __('settlementpayout::app.reconciliation.import-accepted'), 202);
    }

    public function importEntries(ListPayoutReconciliationEntriesRequest $request, int $import): JsonResponse
    {
        return $this->successResponse(new PayoutReconciliationCollection(
            $this->reconciliation->listEntries($this->tenantId(), $import, $request->validated()),
        ));
    }

    public function exceptions(ListPayoutReconciliationEntriesRequest $request): JsonResponse
    {
        return $this->successResponse(new PayoutReconciliationCollection(
            $this->reconciliation->listEntries($this->tenantId(), null, $request->validated()),
        ));
    }

    public function unreconciledPayouts(ListUnreconciledPayoutsRequest $request): JsonResponse
    {
        $page = $this->reconciliation->listUnreconciledPayouts($this->tenantId(), $request->validated());

        return $this->paginatedResponse($page, $page->items());
    }

    public function showEntry(int $entry): JsonResponse
    {
        return $this->entryResponse($this->reconciliation->detail($this->tenantId(), $entry));
    }

    public function recheck(int $entry): JsonResponse
    {
        return $this->entryResponse($this->reconciliation->recheck($this->tenantId(), $entry));
    }

    public function acknowledge(AcknowledgePayoutReconciliationRequest $request, int $entry): JsonResponse
    {
        return $this->entryResponse($this->reconciliation->acknowledge($this->tenantId(), $entry,
            (int) $request->user('tenant-api')->getAuthIdentifier(), $request->validated('classification_version'), $request->validated('reason')));
    }

    public function postReturn(AcknowledgePayoutReconciliationRequest $request, int $entry): JsonResponse
    {
        $posting = $this->reconciliation->postReturn($this->tenantId(), $entry,
            (int) $request->user('tenant-api')->getAuthIdentifier(), $request->validated('classification_version'), $request->validated('reason'));

        return $this->successResponse(new PayoutReturnPostingResource($posting), statusCode: $posting->wasRecentlyCreated ? 201 : 200);
    }

    private function entryResponse(array $result): JsonResponse
    {
        return $this->successResponse([
            'entry' => new PayoutReconciliationEntryResource($result['entry']),
            'reviews' => PayoutReconciliationReviewResource::collection($result['reviews']),
            'return_posting' => $result['return_posting'] === null ? null : new PayoutReturnPostingResource($result['return_posting']),
        ]);
    }

    private function paginatedResponse(LengthAwarePaginator $page, iterable $items): JsonResponse
    {
        return $this->successResponse([
            'data' => $items,
            'pagination' => [
                'total' => $page->total(), 'per_page' => $page->perPage(), 'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
            ],
        ]);
    }

    private function tenantId(): int
    {
        return $this->context->id() ?? throw new TenantContextMissing(self::class);
    }
}
