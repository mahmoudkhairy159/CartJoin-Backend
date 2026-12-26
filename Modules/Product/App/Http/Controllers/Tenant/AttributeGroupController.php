<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Product\App\Contracts\AttributeGroupServiceInterface;
use Modules\Product\App\Http\Requests\Tenant\AttributeGroup\StoreAttributeGroupRequest;
use Modules\Product\App\Http\Requests\Tenant\AttributeGroup\UpdateAttributeGroupRequest;
use Modules\Product\App\resources\Tenant\AttributeGroup\AttributeGroupCollection;
use Modules\Product\App\resources\Tenant\AttributeGroup\AttributeGroupResource;

class AttributeGroupController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected AttributeGroupServiceInterface $groupService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:catalog.attributes.manage'])->only(['index', 'show', 'store', 'update', 'destroy']);
    }

    protected function getService(): AttributeGroupServiceInterface
    {
        return $this->groupService;
    }

    protected function resourceClass(): string
    {
        return AttributeGroupResource::class;
    }

    protected function collectionClass(): string
    {
        return AttributeGroupCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'sort_order',
        ];
    }

    public const INDEX_FILTERS = ['search'];

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['attributes'];
    }

    protected function createdMessage(): string
    {
        return __('product::app.attribute-groups.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('product::app.attribute-groups.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('product::app.attribute-groups.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('product::app.attribute-groups.not-found');
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    protected function requireTenantOwnership(int $id): void
    {
        $group = $this->groupService->findOneById($id);

        if ((int) $group->tenant_id !== $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreAttributeGroupRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateAttributeGroupRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
