<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\TenantAdmin\App\Contracts\TenantOwnershipTransferInterface;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\AcceptTenantOwnershipRequest;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\TransferTenantOwnershipRequest;

final class TenantOwnershipController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly TenantOwnershipTransferInterface $transfers, private readonly TenantContextInterface $context)
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:my-tenant-management.update-owners')->only('transfer');
    }

    public function show(Request $request): JsonResponse
    {
        return $this->successResponse($this->transfers->pending((int) $this->context->id(), $request->user('tenant-api')));
    }

    public function transfer(TransferTenantOwnershipRequest $request): JsonResponse
    {
        $transfer = $this->transfers->request((int) $this->context->id(), $request->user('tenant-api'), (int) $request->validated('admin_id'),
            $request->validated('reason'), $request->validated('current_password'));

        return $this->successResponse($transfer, '', 202);
    }

    public function accept(AcceptTenantOwnershipRequest $request, int $id): JsonResponse
    {
        $this->transfers->accept((int) $this->context->id(), $request->user('tenant-api'), $id, $request->validated('current_password'));

        return $this->messageResponse(__('tenantadmin::app.staff.ownership-transferred'));
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $this->transfers->cancel((int) $this->context->id(), $request->user('tenant-api'), $id);

        return $this->successResponse(null);
    }
}
