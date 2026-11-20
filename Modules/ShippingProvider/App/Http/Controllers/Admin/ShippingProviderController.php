<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Admin;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\ShippingProvider\App\Contracts\ShippingProviderServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Admin\ShippingProvider\StoreShippingProviderRequest;
use Modules\ShippingProvider\App\Http\Requests\Admin\ShippingProvider\UpdateShippingProviderRequest;
use Modules\ShippingProvider\App\resources\Admin\ShippingProvider\ShippingProviderCollection;
use Modules\ShippingProvider\App\resources\Admin\ShippingProvider\ShippingProviderResource;

class ShippingProviderController extends BaseController
{
    public function __construct(
        protected ShippingProviderServiceInterface $providerService,
    ) {
        $this->middleware('auth:admin-api');
        $this->middleware('permission:shipping-providers.show')->only(['index', 'show']);
        $this->middleware('permission:shipping-providers.create')->only(['store']);
        $this->middleware('permission:shipping-providers.update')->only(['update']);
        $this->middleware('permission:shipping-providers.destroy')->only(['destroy']);
    }

    protected function getService(): ShippingProviderServiceInterface
    {
        return $this->providerService;
    }

    protected function resourceClass(): string
    {
        return ShippingProviderResource::class;
    }

    protected function collectionClass(): string
    {
        return ShippingProviderCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'supportsLabels', 'supportsTracking', 'dateRange']);
    }

    /**
     * ShippingProvider is a global registry with no tenant() relation — override the
     * BaseController default (['tenant']) to avoid a RelationNotFoundException.
     */
    protected function indexWith(): array
    {
        return [];
    }

    /**
     * Detail payload for the platform-admin registry screen.
     *
     * `shipping_providers` itself holds only 8 columns, so everything that
     * makes the detail page useful is an aggregate over the three relations
     * that point back at it. The two "recent activity" sets are hard-capped
     * at 10 rows, newest first, and are deliberately NOT paginated: there is
     * no admin list endpoint for labels or rate quotes, so a bounded preview
     * is the honest shape (the UI states the cap explicitly).
     *
     * `tenant` is loaded as a full relation, never a column projection, so
     * the translatable `name` resolves through Astrotomic.
     *
     * Both activity sets order by `created_at` desc **and then `id` desc**.
     * The id tiebreaker is load-bearing, not decoration: `created_at` has
     * second precision, so a burst of labels written in the same second ties,
     * and "the 10 newest" then depends on whatever order the storage engine
     * feels like returning — the preview could show the oldest of the tied
     * rows and drop the newest. `id` is monotonic, so it settles the tie the
     * way a reader expects.
     */
    protected function showWith(): array
    {
        // `shipment.order` feeds the readable order number on the recent
        // labels/quotes rows — bounded by the limit(10) of each roster.
        return [
            'tenantBindings' => fn ($query) => $query->with('tenant.translations')->orderBy('id'),
            'labels' => fn ($query) => $query->with(['tenant.translations', 'shipment.order'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(10),
            'rateQuotes' => fn ($query) => $query->with(['tenant.translations', 'currency', 'shipment.order'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(10),
        ];
    }

    /**
     * Adoption/usage aggregates.
     *
     * NOTE: TenantShippingProvider's ActiveScope no-ops on the admin-api
     * guard, so `active_tenant_bindings_count` MUST state `is_active` itself
     * — without the explicit predicate it would equal the total.
     */
    protected function showWithCount(): array
    {
        return [
            'tenantBindings',
            'tenantBindings as active_tenant_bindings_count' => fn ($query) => $query->where('is_active', 1),
            'tenantBindings as credentialed_tenant_bindings_count' => fn ($query) => $query->whereNotNull('credentials'),
            'tenantBindings as vendor_label_purchase_tenants_count' => fn ($query) => $query->where('vendor_label_purchase_enabled', 1),
            'labels',
            'rateQuotes',
            'rateQuotes as active_rate_quotes_count' => fn ($query) => $query->unexpired(),
        ];
    }

    /**
     * ShippingProvider has no tenant column at all — the registry is global.
     */
    protected function showSelected(): array
    {
        return [];
    }

    protected function createdMessage(): string
    {
        return __('shippingprovider::app.admin.shipping_providers.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('shippingprovider::app.admin.shipping_providers.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('shippingprovider::app.admin.shipping_providers.deleted-successfully');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreShippingProviderRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    /**
     * Overridden rather than delegated to handleShow() because the payload
     * needs two aggregates BaseService::findOneById() cannot express: a
     * `loadMax` over each activity relation and a grouped Shipment status
     * tally reached through shipment_labels. Follows the house precedent in
     * Modules/Tenant/App/Http/Controllers/Admin/TenantController::show().
     */
    public function show(int $id): JsonResponse
    {
        try {
            $data = $this->providerService->findOneById(
                (int) $id,
                $this->showWith(),
                $this->showSelected(),
                $this->showWithCount(),
            );

            if (! $data) {
                return $this->errorResponse([], $this->notFoundMessage(), 404);
            }

            $this->providerService->attachShowAggregates($data);

            return $this->successResponse(new ShippingProviderResource($data));
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateShippingProviderRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }

    protected function handleNotFoundException(Exception $e): JsonResponse
    {
        if ($e instanceof ValidationException) {
            return $this->errorResponse($e->errors(), $e->getMessage(), 422);
        }

        return parent::handleNotFoundException($e);
    }
}
