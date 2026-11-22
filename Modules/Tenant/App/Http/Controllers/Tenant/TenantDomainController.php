<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\Tenant\App\Http\Requests\Tenant\ClaimTenantDomainRequest;
use Modules\Tenant\App\resources\Tenant\TenantDomain\TenantDomainResource;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class TenantDomainController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly TenantDomainServiceInterface $service, private readonly TenantContextInterface $context)
    {
        $this->middleware(['auth:tenant-api', 'tenantPermission:storefront.settings.manage']);
    }

    public function index(): JsonResponse
    {
        return $this->successResponse(TenantDomainResource::collection($this->service->list($this->tenantId())));
    }

    public function store(ClaimTenantDomainRequest $request): JsonResponse
    {
        return $this->write(fn () => $this->service->claim($this->tenantId(), $request->validated('hostname'), $this->actor()), 201);
    }

    public function verify(int $id): JsonResponse
    {
        return $this->write(fn () => $this->service->verify($this->tenantId(), $id, $this->actor()));
    }

    public function setPrimary(int $id): JsonResponse
    {
        return $this->write(fn () => $this->service->setPrimary($this->tenantId(), $id, $this->actor()));
    }

    public function revoke(int $id): JsonResponse
    {
        return $this->write(fn () => $this->service->revoke($this->tenantId(), $id, $this->actor()));
    }

    private function tenantId(): int
    {
        return $this->context->id() ?? abort(404);
    }

    private function actor(): TenantAdmin
    {
        return Auth::guard('tenant-api')->user();
    }

    private function write(callable $operation, int $status = 200): JsonResponse
    {
        try {
            return $this->successResponse(new TenantDomainResource($operation()), statusCode: $status);
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->errors(), $exception->getMessage(), 422);
        }
    }
}
