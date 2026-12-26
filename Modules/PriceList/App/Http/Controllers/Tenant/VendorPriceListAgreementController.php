<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementInterface;
use Modules\PriceList\App\Exceptions\PriceListRevisionConflict;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\IndexVendorPriceListAgreementsRequest;
use Modules\PriceList\App\Http\Requests\Tenant\PriceList\RequestVendorPriceListAgreement;
use Modules\PriceList\App\resources\Tenant\PriceList\VendorPriceListProposalResource;

final class VendorPriceListAgreementController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly VendorPriceListAgreementInterface $agreements, private readonly TenantContextInterface $tenant) {}

    public function index(IndexVendorPriceListAgreementsRequest $request, int $id): JsonResponse
    {
        $page = $this->agreements->forList($this->tenant->id() ?? abort(404), $id, $request->perPage());

        return $this->successResponse($page->through(fn ($proposal) => new VendorPriceListProposalResource($proposal)));
    }

    public function store(RequestVendorPriceListAgreement $request, int $id): JsonResponse
    {
        try {
            $proposal = $this->agreements->request($this->tenant->id() ?? abort(404), $id, (int) auth('tenant-api')->id(), $request->validated());

            return $this->successResponse(new VendorPriceListProposalResource($proposal), statusCode: $proposal->wasRecentlyCreated ? 201 : 200);
        } catch (PriceListRevisionConflict $error) {
            return response()->json(['data' => ['current_revision' => $error->currentRevision], 'success' => false,
                'message' => $error->getMessage(), 'statusCode' => 409], 409);
        } catch (ValidationException $error) {
            return $this->errorResponse($error->errors(), __('basemodule::app.validation-error-message'), 422);
        }
    }
}
