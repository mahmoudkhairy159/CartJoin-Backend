<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Payment\App\Contracts\PaymentGatewayRepositoryInterface;
use Modules\Payment\App\Http\Requests\Tenant\PaymentGateway\StorePaymentGatewayRequest;
use Modules\Payment\App\Http\Requests\Tenant\PaymentGateway\UpdatePaymentGatewayRequest;
use Modules\Payment\App\Http\Resources\Tenant\PaymentGateway\PaymentGatewayCollection;
use Modules\Payment\App\Http\Resources\Tenant\PaymentGateway\PaymentGatewayResource;
use Modules\Payment\App\Models\PaymentGateway;

class PaymentGatewayController extends BaseController
{
    public function __construct(
        protected PaymentGatewayRepositoryInterface $gatewayRepository
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:payment-gateways.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:payment-gateways.create')->only(['store']);
        $this->middleware('tenantPermission:payment-gateways.update')->only(['update']);
        $this->middleware('tenantPermission:payment-gateways.destroy')->only(['destroy']);
    }

    protected function getService(): PaymentGatewayRepositoryInterface
    {
        return $this->gatewayRepository;
    }

    protected function resourceClass(): string
    {
        return PaymentGatewayResource::class;
    }

    protected function collectionClass(): string
    {
        return PaymentGatewayCollection::class;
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
        return Auth::guard('tenant-api')->user()?->tenant_id;
    }

    /**
     * Enforce tenant ownership — cross-tenant requests return 404 (Constitution I).
     */
    protected function requireTenantOwnership(int $id): PaymentGateway
    {
        return $this->gatewayRepository->findById($id, $this->resolvedTenantId());
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->gatewayRepository->list(
                tenantId: $this->resolvedTenantId(),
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
            $data = $request->validated();
            $data['tenant_id'] = $this->resolvedTenantId();

            $this->gatewayRepository->create($data);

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
            $this->requireTenantOwnership($id);

            $this->gatewayRepository->update($request->validated(), $id);

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            $this->gatewayRepository->delete($id);

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
