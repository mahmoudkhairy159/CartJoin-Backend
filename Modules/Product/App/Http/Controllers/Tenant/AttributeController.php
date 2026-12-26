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
use Modules\Product\App\Contracts\AttributeServiceInterface;
use Modules\Product\App\Http\Requests\Tenant\Attribute\StoreAttributeRequest;
use Modules\Product\App\Http\Requests\Tenant\Attribute\UpdateAttributeRequest;
use Modules\Product\App\resources\Tenant\Attribute\AttributeCollection;
use Modules\Product\App\resources\Tenant\Attribute\AttributeResource;

class AttributeController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected AttributeServiceInterface $attributeService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:catalog.attributes.manage'])->only(['index', 'show', 'store', 'update', 'destroy']);
    }

    protected function getService(): AttributeServiceInterface
    {
        return $this->attributeService;
    }

    protected function resourceClass(): string
    {
        return AttributeResource::class;
    }

    protected function collectionClass(): string
    {
        return AttributeCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'type',
            'sort_order',
        ];
    }

    public const INDEX_FILTERS = ['search', 'type', 'attributeGroupId', 'isFilterable', 'isRequired'];

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['translations', 'attributeGroup.translations', 'values.translations'];
    }

    protected function showWith(): array
    {
        return $this->indexWith();
    }

    protected function createdMessage(): string
    {
        return __('product::app.attributes.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('product::app.attributes.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('product::app.attributes.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('product::app.attributes.not-found');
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
        $attribute = $this->attributeService->findOneById($id);

        if ((int) $attribute->tenant_id !== $this->resolvedTenantId()) {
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

    public function store(StoreAttributeRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateAttributeRequest $request, int $id): JsonResponse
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
