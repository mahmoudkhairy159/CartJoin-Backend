<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Http\Requests\CreditNoteIndexRequest;
use Modules\Invoice\App\Http\Resources\Tenant\CreditNote\CreditNoteCollection;
use Modules\Invoice\App\Http\Resources\Tenant\CreditNote\CreditNoteResource;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CreditNoteController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly CreditNoteServiceInterface $creditNoteService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:credit-notes.show')->only(['index', 'show', 'pdf']);
    }

    /**
     * Tenant identity comes from the authenticated claim only — never from a
     * client-supplied X-Tenant-ID (constitution: tenant isolation).
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(CreditNoteIndexRequest $request): JsonResponse
    {
        $paginator = $this->creditNoteService->list(
            $this->resolvedTenantId(),
            $request->filters(),
            PerPage::cap($request->validated('per_page')),
        );

        return $this->successResponse(
            new CreditNoteCollection($paginator),
            __('invoice::app.credit-notes.list-retrieved'),
        );
    }

    public function show(int $creditNote): JsonResponse
    {
        $found = $this->creditNoteService->detailForTenant($this->resolvedTenantId(), $creditNote);

        if (! $found) {
            abort(404, __('invoice::app.errors.credit-note-not-found'));
        }

        return $this->successResponse(
            new CreditNoteResource($found),
            __('invoice::app.credit-notes.retrieved'),
        );
    }

    public function pdf(int $creditNote): JsonResponse|StreamedResponse
    {
        $found = $this->creditNoteService->findForTenant($this->resolvedTenantId(), $creditNote);

        if (! $found) {
            abort(404, __('invoice::app.errors.credit-note-not-found'));
        }

        if (empty($found->pdf_path)) {
            return $this->successResponse(['status' => 'pending'], __('invoice::app.invoices.not-ready'), 202);
        }

        $disk = config('invoice.pdf_disk', 'local');

        return Storage::disk($disk)->download($found->pdf_path, $found->credit_note_number.'.pdf');
    }
}
