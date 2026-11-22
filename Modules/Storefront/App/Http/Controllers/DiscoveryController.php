<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Storefront\App\Contracts\DiscoveryServiceInterface;
use Modules\Storefront\App\Http\Requests\Discovery\PublicationRequest;
use Modules\Storefront\App\Http\Requests\Discovery\ReviewRequest;

final class DiscoveryController
{
    use ApiResponseTrait;

    public function __construct(private DiscoveryServiceInterface $service, private TenantContextInterface $context) {}

    public function browse(Request $request): JsonResponse
    {
        $query = $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $perPage = min(24, ApiPagination::limit($request->query('per_page'), 24));
        $result = $this->service->browse(max(0, $request->integer('cursor', $request->integer('after'))), $perPage, $query['q'] ?? '');

        return $this->cursorResponse($result['offers'], $result['next_cursor'], $perPage);
    }

    public function browseStores(Request $request): JsonResponse
    {
        $query = $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $perPage = min(24, ApiPagination::limit($request->query('per_page'), 24));
        $result = $this->service->browseStores(max(0, $request->integer('cursor', $request->integer('after'))), $perPage, $query['q'] ?? '');

        return $this->cursorResponse($result['stores'], $result['next_cursor'], $perPage);
    }

    public function purchases(Request $request): JsonResponse
    {
        $user = auth('user-api')->user();
        abort_unless($user && $user->is_active && ! $user->is_guest && ! $user->blocked && ! $user->deleted_by_user_at, 403);

        return $this->successResponse($this->service->purchases((int) auth('user-api')->id(), max(1, $request->integer('page', 1)), ApiPagination::limit($request->query('per_page'), 20)))->header('Cache-Control', 'private, no-store');
    }

    public function workspace(Request $request): JsonResponse
    {
        return $this->successResponse($this->service->workspace($this->tenantId(), null, max(1, $request->integer('page', 1)), ApiPagination::limit($request->query('per_page'), 20)));
    }

    public function catalog(Request $request): JsonResponse
    {
        return $this->successResponse($this->service->catalog($this->tenantId(), $request->string('search')->toString(), max(1, $request->integer('page', 1)), ApiPagination::limit($request->query('per_page'), 20)));
    }

    public function store(PublicationRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->optInStore($this->tenantId(), $request->validated()));
    }

    public function offer(PublicationRequest $request, int $product): JsonResponse
    {
        return $this->successResponse($this->service->optInOffer($this->tenantId(), $product, $request->boolean('opted_in')));
    }

    public function vendor(Request $request): JsonResponse
    {
        return $this->successResponse($this->service->workspace($this->tenantId(), $this->vendorId(), max(1, $request->integer('page', 1)), ApiPagination::limit($request->query('per_page'), 20)));
    }

    public function consent(PublicationRequest $request): JsonResponse
    {
        return $this->successResponse($this->service->vendorConsent($this->tenantId(), $this->vendorId(), $request->boolean('opted_in')));
    }

    public function queue(Request $request): JsonResponse
    {
        return $this->successResponse($this->service->reviewQueue(max(1, $request->integer('page', 1)), ApiPagination::limit($request->query('per_page'), 20)));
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
