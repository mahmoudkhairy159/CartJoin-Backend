<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Http\Requests\Tenant\Banner\StoreBannerRequest;
use Modules\Banner\App\Http\Requests\Tenant\Banner\UpdateBannerRequest;
use Modules\Banner\App\resources\Tenant\Banner\BannerCollection;
use Modules\Banner\App\resources\Tenant\Banner\BannerResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;

class BannerController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected BannerServiceInterface $bannerService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:banners.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:banners.create'])->only(['store']);
        $this->middleware(['tenantPermission:banners.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['tenantPermission:banners.destroy'])->only(['destroy']);
    }

    protected function getService(): BannerServiceInterface
    {
        return $this->bannerService;
    }

    protected function resourceClass(): string
    {
        return BannerResource::class;
    }

    protected function collectionClass(): string
    {
        return BannerCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'sort_order',
            'is_active',
            'starts_at',
            'ends_at',
        ];
    }

    /**
     * Resolve the authenticated tenant's ID from the active guard.
     * Called within action methods — after auth middleware has run.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public const INDEX_FILTERS = ['search', 'isActive', 'placement', 'dateRange'];

    /**
     * Force-scope every list to the authenticated tenant (Principle I).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function showWith(): array
    {
        return ['translations'];
    }

    protected function createdMessage(): string
    {
        return __('banner::app.banners.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('banner::app.banners.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('banner::app.banners.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('banner::app.banners.not-found');
    }

    /**
     * Guard every single-record action against cross-tenant access.
     *
     * Returns a 404 response when the banner is missing OR belongs to another
     * tenant — never 403, so tenant existence cannot be enumerated
     * (Principle I). The status is decided structurally rather than by
     * sniffing an exception message, which would misclassify as 500 under a
     * non-English locale.
     *
     * @return JsonResponse|null Null when the caller owns the record.
     */
    protected function guardTenantOwnership(int $id): ?JsonResponse
    {
        try {
            $banner = $this->bannerService->findOneById($id);
        } catch (Exception) {
            return $this->notFoundResponse();
        }

        return (int) $banner->tenant_id === $this->resolvedTenantId()
            ? null
            : $this->notFoundResponse();
    }

    protected function notFoundResponse(): JsonResponse
    {
        return $this->errorResponse([], $this->notFoundMessage(), 404);
    }

    protected function internalServerErrorResponse(Exception $exception): JsonResponse
    {
        if ($exception instanceof AuthorizationException) {
            return $this->errorResponse([], $exception->getMessage(), 403);
        }

        return parent::internalServerErrorResponse($exception);
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->handleShow($id);
    }

    public function store(StoreBannerRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateBannerRequest $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->handleDestroy($id);
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        if ($guard = $this->guardTenantOwnership($id)) {
            return $guard;
        }

        try {
            $this->bannerService->toggleIsActive($id);

            return $this->messageResponse(
                __('banner::app.banners.is-active-updated-successfully'),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
