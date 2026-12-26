<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Storefront\App\Contracts\DiscoveryServiceInterface;
use Modules\Storefront\App\Http\Requests\Admin\DiscoveryQueueRequest;
use Modules\Storefront\App\Http\Requests\Discovery\BrowseOffersRequest;
use Modules\Storefront\App\Http\Requests\Discovery\BrowseStoresRequest;
use Modules\Storefront\App\Http\Requests\Discovery\PublicationRequest;
use Modules\Storefront\App\Http\Requests\Discovery\ReviewRequest;
use Modules\Storefront\App\Http\Requests\Platform\CustomerPurchasesRequest;
use Modules\Storefront\App\Http\Requests\Tenant\DiscoveryCatalogRequest;
use Modules\Storefront\App\Http\Requests\Tenant\DiscoveryWorkspaceRequest;
use Modules\Storefront\App\Http\Requests\Vendor\DiscoveryVendorRequest;

final class DiscoveryController
{
    use ApiResponseTrait;

    public function __construct(private DiscoveryServiceInterface $service, private TenantContextInterface $context) {}

    public function browse(BrowseOffersRequest $request): JsonResponse
    {
        $result = $this->service->browse($request->cursor(), $request->perPage(), $request->searchTerm());

        return $this->cursorResponse($result['offers'], $result['next_cursor'], $request->perPage());
    }

    public function browseStores(BrowseStoresRequest $request): JsonResponse
    {
        $result = $this->service->browseStores($request->cursor(), $request->perPage(), $request->searchTerm());

        return $this->cursorResponse($result['stores'], $result['next_cursor'], $request->perPage());
    }

    public function purchases(CustomerPurchasesRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->purchases((int) $request->user('user-api')->id, $request->page(), $request->perPage()))->header('Cache-Control', 'private, no-store');
    }

    public function workspace(DiscoveryWorkspaceRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->workspace($this->tenantId(), null, $request->page(), $request->perPage()));
    }

    public function catalog(DiscoveryCatalogRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->catalog($this->tenantId(), (string) $request->validated('search'), $request->page(), $request->perPage()));
    }

    public function store(PublicationRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->optInStore($this->tenantId(), $request->validated()));
    }

    public function offer(PublicationRequest $request, int $product): JsonResponse
    {
        return $this->successResponse($this->service->optInOffer($this->tenantId(), $product, $request->boolean('opted_in')));
    }

    public function vendor(DiscoveryVendorRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->workspace($this->tenantId(), $this->vendorId(), $request->page(), $request->perPage()));
    }

    public function consent(PublicationRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->vendorConsent($this->tenantId(), $this->vendorId(), $request->boolean('opted_in')));
    }

    public function queue(DiscoveryQueueRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->reviewQueue($request->page(), $request->perPage()));
    }

    public function reviewStore(ReviewRequest $request, int $tenant): JsonResponse
    {
        return $this->successResponse($this->service->review($tenant, null, $request->boolean('approved'), $request->string('notes')->toString(), (int) auth('admin-api')->id(), $request->integer('revision')));
    }

    public function reviewOffer(ReviewRequest $request, int $tenant, int $product): JsonResponse
    {
        return $this->successResponse($this->service->review($tenant, $product, $request->boolean('approved'), $request->string('notes')->toString(), (int) auth('admin-api')->id(), $request->integer('revision'), $request->input('source_hash')));
    }

    private function tenantId(): int
    {
        abort_if($this->context->id() === null, 404);

        return (int) $this->context->id();
    }

    private function cursorResponse(array $items, ?int $next, int $perPage): JsonResponse
    {
        return $this->successResponse([
            'data' => $items,
            'pagination' => [
                'mode' => 'cursor',
                'per_page' => $perPage,
                'current_page' => null,
                'last_page' => null,
                'total' => null,
                'from' => null,
                'to' => null,
                'next_cursor' => $next,
                'prev_cursor' => null,
            ],
        ])->header('Cache-Control', 'no-store');
    }

    private function vendorId(): int
    {
        $id = auth('vendor-api')->user()?->vendor_id;
        abort_if(! $id, 404);

        return (int) $id;
    }
}
