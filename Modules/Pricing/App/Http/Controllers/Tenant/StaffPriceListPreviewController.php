<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Pricing\App\Contracts\StaffPriceListPreviewInterface;
use Modules\Pricing\App\Http\Requests\Tenant\StaffPriceListPreviewRequest;

class StaffPriceListPreviewController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly StaffPriceListPreviewInterface $previews) {}

    public function show(StaffPriceListPreviewRequest $request, int $id, TenantContextInterface $tenant): JsonResponse
    {
        try {
            $tenantId = $tenant->id() ?? throw new ModelNotFoundException;

            return $this->successResponse($this->previews->preview($tenantId, $id, $request->validated()))
                ->header('Cache-Control', 'private, no-store');
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('pricing::app.product-price.not-found'), 404)
                ->header('Cache-Control', 'private, no-store');
        } catch (ValidationException $error) {
            return $this->errorResponse($error->errors(), __('basemodule::app.validation-error-message'), 422)
                ->header('Cache-Control', 'private, no-store');
        }
    }
}
