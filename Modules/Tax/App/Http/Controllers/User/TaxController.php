<?php

declare(strict_types=1);

namespace Modules\Tax\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Tax\App\Contracts\TaxServiceInterface;
use Modules\Tax\App\Http\Requests\ListTaxesRequest;
use Modules\Tax\App\resources\User\Tax\TaxCollection;
use Modules\Tax\App\resources\User\Tax\TaxResource;

class TaxController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected TaxServiceInterface $taxService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Resolve the customer's tenant_id from the active guard.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListTaxesRequest $request): JsonResponse
    {
        try {
            $data = $this->taxService->getAll(
                ['isActive' => 1, 'tenantId' => $this->resolvedTenantId()],
                with: ['translations', 'country'],
                perPage: (int) $request->validated('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new TaxCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $tax = $this->taxService->findOneById($id, with: ['translations', 'country']);

            if (! $tax->is_active || (int) $tax->tenant_id !== $this->resolvedTenantId()) {
                return $this->errorResponse([], __('tax::app.taxes.not-found'), 404);
            }

            return $this->successResponse(new TaxResource($tax));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('tax::app.taxes.not-found'), 404);
        }
    }
}
