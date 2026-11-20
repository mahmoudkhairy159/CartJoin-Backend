<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;
use Modules\Vendor\App\Exceptions\DuplicatePayoutAccountException;
use Modules\Vendor\App\Exceptions\PayoutAccountDestinationChangedException;
use Modules\Vendor\App\Http\Requests\Admin\VendorPayoutAccount\StoreVendorPayoutAccountRequest;
use Modules\Vendor\App\Http\Requests\Admin\VendorPayoutAccount\UpdateVendorPayoutAccountRequest;
use Modules\Vendor\App\Http\Requests\Admin\VendorPayoutAccount\VerifyVendorPayoutAccountRequest;
use Modules\Vendor\App\resources\Admin\VendorPayoutAccount\VendorPayoutAccountCollection;
use Modules\Vendor\App\resources\Admin\VendorPayoutAccount\VendorPayoutAccountResource;

/**
 * Platform-admin management of vendor payout accounts (full CRUD plus
 * verify/unverify). The admin guard is global, so lookups are not scoped.
 */
class VendorPayoutAccountController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected VendorPayoutAccountServiceInterface $vendorPayoutAccountService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vendor-payout-accounts.show'])->only(['index', 'show']);
        $this->middleware(['permission:vendor-payout-accounts.create'])->only(['store']);
        $this->middleware(['permission:vendor-payout-accounts.update'])->only(['update']);
        $this->middleware(['permission:vendor-payout-accounts.destroy'])->only(['destroy']);
        $this->middleware(['permission:vendor-payout-accounts.verify'])->only(['verify', 'unverify']);
    }

    protected function getService(): VendorPayoutAccountServiceInterface
    {
        return $this->vendorPayoutAccountService;
    }

    protected function resourceClass(): string
    {
        return VendorPayoutAccountResource::class;
    }

    protected function collectionClass(): string
    {
        return VendorPayoutAccountCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'vendorId', 'tenantId', 'provider', 'isVerified']);
    }

    protected function indexWith(): array
    {
        // Eager-load translations so `vendor.name` display avoids an N+1.
        return ['vendor.translations', 'tenant'];
    }

    protected function showWith(): array
    {
        return ['vendor.translations', 'tenant'];
    }

    protected function createdMessage(): string
    {
        return __('vendor::app.admin.vendor_payout_accounts.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('vendor::app.admin.vendor_payout_accounts.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('vendor::app.admin.vendor_payout_accounts.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.admin.vendor_payout_accounts.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreVendorPayoutAccountRequest $request): JsonResponse
    {
        try {
            $this->vendorPayoutAccountService->createOne($request->validated());

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (DuplicatePayoutAccountException $e) {
            return $this->errorResponse([], $e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateVendorPayoutAccountRequest $request, int $id): JsonResponse
    {
        try {
            $this->vendorPayoutAccountService->updateOne($request->validated(), $id);

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (DuplicatePayoutAccountException $e) {
            return $this->errorResponse([], $e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }

    public function verify(VerifyVendorPayoutAccountRequest $request, int $id): JsonResponse
    {
        try {
            $this->vendorPayoutAccountService->verify(
                $id,
                (int) $request->validated('destination_revision'),
                $request->validated('evidence_reference'),
                (int) $request->user($this->guard)->getAuthIdentifier(),
            );

            return $this->messageResponse(
                __('vendor::app.admin.vendor_payout_accounts.verified-successfully'),
                true,
                200
            );
        } catch (PayoutAccountDestinationChangedException $e) {
            return $this->errorResponse([], $e->getMessage(), 409);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function unverify(int $id): JsonResponse
    {
        try {
            $this->vendorPayoutAccountService->unverify($id);

            return $this->messageResponse(
                __('vendor::app.admin.vendor_payout_accounts.unverified-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
