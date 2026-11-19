<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditInterface;
use Modules\Invoice\App\Enums\SequenceDocumentType;
use Modules\Invoice\App\Http\Requests\InvoiceSequenceAuditRequest;

final class InvoiceSequenceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly InvoiceSequenceAuditInterface $audit,
        private readonly TenantContextInterface $tenant,
    ) {}

    public function integrity(InvoiceSequenceAuditRequest $request): JsonResponse
    {
        return $this->successResponse($this->audit->integrity($this->tenantId($request)), __('invoice::app.sequences.integrity-retrieved'));
    }

    public function exceptions(InvoiceSequenceAuditRequest $request): JsonResponse
    {
        return $this->successResponse($this->audit->exceptions($this->tenantId($request), $request->validated()));
    }

    public function document(InvoiceSequenceAuditRequest $request, string $documentType, int $document): JsonResponse
    {
        $type = $documentType === 'credit_note' ? SequenceDocumentType::CREDIT_NOTE : SequenceDocumentType::INVOICE;

        return $this->successResponse($this->audit->document($this->tenantId($request), $type, $document));
    }

    private function tenantId(InvoiceSequenceAuditRequest $request): ?int
    {
        if ($request->routeIs('admin-api.*')) {
            $requested = $request->validated('tenant_id');

            return $requested === null ? null : (int) $requested;
        }

        return $this->tenant->id() ?? throw new ModelNotFoundException;
    }
}
