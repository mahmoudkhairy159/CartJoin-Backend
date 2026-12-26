<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantPageRequest;
use Modules\Auth\App\Traits\ResolvesTenantAuthContext;
use Modules\TenantAdmin\App\Contracts\TenantAdminInvitationServiceInterface;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\AcceptTenantAdminInvitationRequest;
use Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin\StoreTenantAdminInvitationRequest;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdmin\TenantAdminInvitationResource;

final class TenantAdminInvitationController extends Controller
{
    use ApiResponseTrait, ResolvesTenantAuthContext;

    public function __construct(private readonly TenantAdminInvitationServiceInterface $invitations)
    {
        $this->middleware('auth:tenant-api')->except('accept');
        $this->middleware('tenantPermission:tenant-admins.show')->only('index');
        $this->middleware('tenantPermission:tenant-admins.create')->only(['store', 'resend']);
        $this->middleware('tenantPermission:tenant-admins.destroy')->only('destroy');
    }

    public function index(TenantPageRequest $request): JsonResponse
    {
        $page = $this->invitations->list(Auth::guard('tenant-api')->user(), $request->pageSize());

        return $this->successResponse(TenantAdminInvitationResource::collection($page)->response()->getData(true));
    }

    public function store(StoreTenantAdminInvitationRequest $request): JsonResponse
    {
        $invitation = $this->invitations->invite(Auth::guard('tenant-api')->user(), $request->validated());

        return $this->successResponse(new TenantAdminInvitationResource($invitation), '', 201);
    }

    public function resend(int $id): JsonResponse
    {
        $invitation = $this->invitations->resend(Auth::guard('tenant-api')->user(), $id);

        return $this->successResponse(new TenantAdminInvitationResource($invitation));
    }

    public function destroy(int $id): JsonResponse
    {
        $this->invitations->revoke(Auth::guard('tenant-api')->user(), $id);

        return $this->messageResponse(__('tenantadmin::app.staff.invitation-revoked'));
    }

    public function accept(AcceptTenantAdminInvitationRequest $request): JsonResponse
    {
        $this->invitations->accept($this->resolveTenantAuthContext(), $request->validated('token'), $request->validated('password'));

        return $this->messageResponse(__('tenantadmin::app.staff.invitation-accepted'), true, 201);
    }
}
