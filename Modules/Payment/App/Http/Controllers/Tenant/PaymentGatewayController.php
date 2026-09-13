<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Payment\App\Contracts\PaymentGatewayServiceInterface;
use Modules\Payment\App\Http\Requests\Tenant\PaymentGateway\StorePaymentGatewayRequest;
use Modules\Payment\App\Http\Requests\Tenant\PaymentGateway\UpdatePaymentGatewayRequest;
use Modules\Payment\App\Http\Resources\Tenant\PaymentGateway\PaymentGatewayCollection;
use Modules\Payment\App\Http\Resources\Tenant\PaymentGateway\PaymentGatewayResource;
use Modules\Payment\App\Models\PaymentGateway;

class PaymentGatewayController extends BaseController
{
    public function __construct(
        protected PaymentGatewayServiceInterface $gatewayService
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:payment-gateways.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:payment-gateways.create')->only(['store']);
        $this->middleware('tenantPermission:payment-gateways.update')->only(['update']);
        $this->middleware('tenantPermission:payment-gateways.destroy')->only(['destroy']);
    }

    protected function getService(): PaymentGatewayServiceInterface
    {
        return $this->gatewayService;
    }

    protected function resourceClass(): string
    {
        return PaymentGatewayResource::class;
    }

    protected function collectionClass(): string
    {
        return PaymentGatewayCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'is_active',
            'sort_order',
        ];
    }

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'provider', 'isActive']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return [];
    }

    protected function showWith(): array
    {
        return [];
    }

    protected function createdMessage(): string
    {
        return __('payment::app.payment-gateways.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('payment::app.payment-gateways.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('payment::app.payment-gateways.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('payment::app.payment-gateways.not-found');
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    /**
     * Enforce tenant ownership — cross-tenant requests return 404 (Constitution I).
     */
    protected function requireTenantOwnership(int $id): PaymentGateway
    {
        return $this->gatewayService->findForTenant($id, (int) $this->resolvedTenantId());
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->gatewayService->listForTenant(
                tenantId: (int) $this->resolvedTenantId(),
                filters: $this->indexFilters($request),
                perPage: (int) $request->get('per_page', 15),
            );

            return $this->successResponse(new PaymentGatewayCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StorePaymentGatewayRequest $request): JsonResponse
    {
        try {
            // tenant_id is stamped by the service from resolved context, so a
            // tenant_id in the payload cannot redirect the write.
            $this->gatewayService->createForTenant(
                $request->validated(),
                (int) $this->resolvedTenantId(),
            );

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $gateway = $this->requireTenantOwnership($id);

            return $this->successResponse(new PaymentGatewayResource($gateway));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdatePaymentGatewayRequest $request, int $id): JsonResponse
    {
        try {
            $this->gatewayService->updateForTenant(
                $request->validated(),
                $id,
                (int) $this->resolvedTenantId(),
            );

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->gatewayService->deleteForTenant($id, (int) $this->resolvedTenantId());

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
