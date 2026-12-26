<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementInterface;
use Modules\PriceList\App\Http\Requests\Vendor\PriceList\IndexVendorPriceListAgreementsRequest;
use Modules\PriceList\App\resources\Tenant\PriceList\VendorPriceListProposalResource;

final class VendorPriceListAgreementController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly VendorPriceListAgreementInterface $agreements, private readonly TenantContextInterface $tenant) {}

    public function index(IndexVendorPriceListAgreementsRequest $request): JsonResponse
    {
        $page = $this->agreements->forVendor($this->tenant->id() ?? abort(404), (int) auth('vendor-api')->user()->vendor_id, $request->perPage());

        return $this->successResponse($page->through(fn ($proposal) => new VendorPriceListProposalResource($proposal)));
    }

    public function decide(int $id, string $decision): JsonResponse
    {
        $actor = auth('vendor-api')->user();
        $proposal = $this->agreements->decide($this->tenant->id() ?? abort(404), (int) $actor->vendor_id, $id, (int) $actor->id, $decision === 'approve');

        return $this->successResponse(new VendorPriceListProposalResource($proposal));
    }
}
