<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\VendorAdmin\App\Contracts\VendorAdminInviteServiceInterface;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdminInvite\AcceptVendorAdminInviteRequest;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdminInvite\ListVendorAdminInvitesRequest;
use Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdminInvite\StoreVendorAdminInviteRequest;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\resources\Vendor\VendorAdminInvite\VendorAdminInviteCollection;

/**
 * GAP-001: vendor-team invitation flow. `accept` is the only unauthenticated
 * action — the recipient does not have a vendor-api session yet.
 */
class VendorAdminInviteController extends Controller
{
    use ApiResponseTrait;

    protected ?int $vendorID;

    public function __construct(
        protected VendorAdminInviteServiceInterface $inviteService,
    ) {
        Auth::setDefaultDriver('vendor-api');
        $this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id;

        $this->middleware('auth:vendor-api')->except(['accept']);
        $this->middleware(['vendorPermission:vendor-staff.show'])->only(['index']);
        $this->middleware(['vendorPermission:vendor-staff.create'])->only(['store', 'resend']);
        $this->middleware(['vendorPermission:vendor-staff.destroy'])->only(['revoke']);
    }

    protected function handleNotFoundException(\Exception $e): JsonResponse
    {
        if (str_contains(strtolower($e->getMessage()), 'not found')) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        }

        return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 500);
    }

    protected function internalServerErrorResponse(\Exception $e): JsonResponse
    {
        return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 500);
    }

    protected function actor(): ?VendorAdmin
    {
        return Auth::guard('vendor-api')->user();
    }

    private function workspaceId(): int
    {
        return app(TenantContextInterface::class)->id() ?? (int) request()->attributes->get('vendor.tenant_id');
    }

    public function index(ListVendorAdminInvitesRequest $request): JsonResponse
    {
        try {
            $data = $this->inviteService->listInvites(
                (int) $this->vendorID,
                $request->filters(),
                (int) $request->validated('per_page', config('app.pagination.per_page', 15))
            );

            return $this->successResponse(new VendorAdminInviteCollection($data));
        } catch (\Exception $e) {
            report($e);

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function store(StoreVendorAdminInviteRequest $request): JsonResponse
    {
        try {
            $this->inviteService->invite($request->validated(), $this->actor(), $this->workspaceId());

            return $this->messageResponse(__('vendoradmin::app.vendor.vendor_staff.invite.sent-successfully'), true, 201);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->errorResponse([], $e->getMessage(), 422);
        }
    }

    public function resend(int $id): JsonResponse
    {
        try {
            $this->inviteService->resend($id, $this->actor(), $this->workspaceId());

            return $this->messageResponse(__('vendoradmin::app.vendor.vendor_staff.invite.resent-successfully'), true, 200);
        } catch (VendorAdminPrivilegeDeniedException $e) {
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function revoke(int $id): JsonResponse
    {
        try {
            $this->inviteService->revoke($id, $this->actor());

            return $this->messageResponse(__('vendoradmin::app.vendor.vendor_staff.invite.revoked-successfully'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Public: the invited recipient accepts using only the emailed token.
     */
    public function accept(AcceptVendorAdminInviteRequest $request): JsonResponse
    {
        try {
            $this->inviteService->accept($request->validated('token'), $request->validated());

            return $this->messageResponse(__('vendoradmin::app.vendor.vendor_staff.invite.accepted-successfully'), true, 201);
        } catch (\Exception $e) {
            return $this->errorResponse([], $e->getMessage(), 422);
        }
    }
}
