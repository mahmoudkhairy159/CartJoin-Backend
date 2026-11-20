<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Product\App\Contracts\AttributeValueServiceInterface;
use Modules\Product\App\Http\Requests\Tenant\AttributeValue\StoreAttributeValueRequest;
use Modules\Product\App\Http\Requests\Tenant\AttributeValue\UpdateAttributeValueRequest;
use Modules\Product\App\Models\AttributeValue;
use Modules\Product\App\resources\Tenant\AttributeValue\AttributeValueCollection;
use Modules\Product\App\resources\Tenant\AttributeValue\AttributeValueResource;

class AttributeValueController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected AttributeValueServiceInterface $valueService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:catalog.attributes.manage'])->only(['index', 'show', 'store', 'update', 'destroy']);
    }

    protected function getService(): AttributeValueServiceInterface
    {
        return $this->valueService;
    }

    protected function resourceClass(): string
    {
        return AttributeValueResource::class;
    }

    protected function collectionClass(): string
    {
        return AttributeValueCollection::class;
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

    protected function createdMessage(): string
    {
        return __('product::app.attribute-values.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('product::app.attribute-values.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('product::app.attribute-values.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('product::app.attribute-values.not-found');
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Values inherit tenant from their parent attribute — verify ownership
     * by walking up attribute → tenant.
     */
    protected function requireTenantOwnership(int $id): void
    {
        $value = AttributeValue::with('attribute')->findOrFail($id);

        if ((int) $value->attribute?->tenant_id !== $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(Request $request): JsonResponse
    {
        // Simple list: values belonging to the tenant's attributes, in the
        // whitelisted order the client asked for (`sort_order` by default —
        // this table has no timestamps to fall back on).
        $sortBy = $this->indexSortBy($request);
        if ($sortBy === null || in_array($sortBy, ['created_at', 'updated_at'], true)) {
            $sortBy = 'sort_order';
        }

        $values = AttributeValue::whereHas('attribute', function ($q) {
            $q->where('tenant_id', $this->resolvedTenantId());
        })
            ->with('translations')
            ->orderBy($sortBy, $this->indexSortDirection($request))
            ->orderBy('id', 'asc')
            ->get();

        return $this->successResponse(AttributeValueResource::collection($values));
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

    public function store(StoreAttributeValueRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateAttributeValueRequest $request, int $id): JsonResponse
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
