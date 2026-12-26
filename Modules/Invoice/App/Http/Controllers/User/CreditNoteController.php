<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Http\Requests\CreditNoteIndexRequest;
use Modules\Invoice\App\Http\Resources\User\CreditNote\BaseCreditNoteResource;
use Modules\Invoice\App\Http\Resources\User\CreditNote\CreditNoteCollection;

class CreditNoteController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly CreditNoteServiceInterface $creditNoteService,
    ) {
        Auth::setDefaultDriver('user-api');
        $this->middleware('auth:user-api');
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    protected function resolvedUserId(): int
    {
        return (int) Auth::guard('user-api')->id();
    }

    /**
     * Own credit notes only, resolved via the owning invoice's user_id
     * (CreditNoteRepository::listForUser()'s whereHas('invoice', ...) join).
     */
    public function index(CreditNoteIndexRequest $request): JsonResponse
    {
        $paginator = $this->creditNoteService->listForUser(
            $this->resolvedUserId(),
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
        $note = $this->creditNoteService->findForUser($this->resolvedUserId(), $this->resolvedTenantId(), $creditNote);

        return $this->successResponse(new BaseCreditNoteResource($note), __('invoice::app.credit-notes.retrieved'));
    }
}
