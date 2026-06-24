<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Contracts\AdminServiceInterface;
use Modules\Admin\App\Http\Requests\Admin\ImportAdminsRequest;
use Modules\Admin\App\Http\Requests\Admin\StoreAdminRequest;
use Modules\Admin\App\Http\Requests\Admin\UpdateAdminRequest;
use Modules\Admin\App\resources\Admin\AdminCollection;
use Modules\Admin\App\resources\Admin\AdminDropdownCollection;
use Modules\Admin\App\resources\Admin\AdminResource;

class AdminController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected AdminServiceInterface $adminService
    ) {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        // permissions
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:admins.show'])->only(['index', 'show']);
        $this->middleware(['permission:admins.create'])->only(['store', 'importAdmins', 'validateImportAdmins']);
        $this->middleware(['permission:admins.update'])->only(['update', 'show']);
        $this->middleware(['permission:admins.destroy'])->only(['destroy']);
        $this->middleware(['permission:admins.export'])->only(['exportAdmins']);

    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $filters = request()->only(['search', 'is_active', 'roleId', 'roleName', 'blocked']);
            $with = ['role'];
            $selected = [];
            $withCount = [];
            $perPage = request()->get('per_page', 10);
            $data = $this->adminService->getAll($filters, $with, $selected, withCount: $withCount, perPage: $perPage);

            return $this->successResponse(new AdminCollection($data));
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function listDropdown()
    {
        try {
            $filters = request()->only(['search', 'is_active', 'roleId', 'roleName', 'blocked']);
            $with = [];
            $selected = ['id', 'name', 'image'];
            $withCount = [];
            $data = $this->adminService->getAll($filters, $with, $selected, perPage: AdminDropdown::perPageFromRequestDefault(10), withCount: $withCount);

            return $this->successResponse(new AdminDropdownCollection($data));
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAdminRequest $request)
    {
        try {
            $data = $request->validated();

            $created = $this->adminService->createOne($data);

            if ($created) {
                return $this->messageResponse(
                    __('admin::app.admins.created-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('admin::app.admins.created-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    /**
     * Show the specified resource.
     */
    public function show(int $id)
    {
        try {
            $with = ['role'];
            $selected = [];
            $withCount = [];
            $data = $this->adminService->findOneById($id, $with, $selected, $withCount);

            return $this->successResponse(new AdminResource($data));
        } catch (Exception $e) {
            return $this->handleAdminActionException($e);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAdminRequest $request, int $id)
    {
        try {
            $data = $request->validated();

            $updated = $this->adminService->updateOne($data, $id);

            if ($updated) {
                return $this->messageResponse(
                    __('admin::app.admins.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('admin::app.admins.updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->handleAdminActionException($e);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id)
    {
        try {
            $deleted = $this->adminService->deleteOne($id);

            if ($deleted) {
                return $this->messageResponse(
                    __('admin::app.admins.deleted-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('admin::app.admins.deleted-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->handleAdminActionException($e);
        }
    }

    /**
     * deactivate the specified admin from storage.
     */
    public function deactivateAdmin(int $id)
    {
        try {
            $isActive = $this->adminService->toggleIsActive($id);

            if ($isActive) {
                return $this->messageResponse(
                    __('admin::app.admins.is-active-updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('admin::app.admins.deactivated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->handleAdminActionException($e);
        }
    }

    /**
     * Import admins from Excel/CSV file.
     */
    public function importAdmins(ImportAdminsRequest $request)
    {
        try {
            $result = $this->adminService->import(
                $request->getFile(),
                $request->getChunkSize(),
                $request->getOverride()
            );

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    400
                );
            }

            return $this->successResponse(
                $result['data'],
                $result['message']
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Validate admin import without persisting (dry-run).
     */
    public function validateImportAdmins(ImportAdminsRequest $request)
    {
        try {
            $result = $this->adminService->validateImport(
                $request->getFile(),
                $request->getChunkSize(),
                $request->getOverride()
            );

            if (! $result['success']) {
                return $this->errorResponse(
                    $result['errors'] ?? [],
                    $result['message'],
                    400
                );
            }

            return $this->successResponse(
                $result['data'],
                $result['message']
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Export admins to Excel file and download directly.
     */
    public function exportAdmins()
    {
        try {
            $result = $this->adminService->export(
                request()->all(),
                1000
            );

            // If result is an array, it means there was an error
            if (is_array($result)) {
                if (! $result['success']) {
                    return $this->errorResponse(
                        $result['errors'] ?? [],
                        $result['message'],
                        400
                    );
                }

                return $this->successResponse(
                    $result['data'],
                    $result['message']
                );
            }

            // If result is not an array, it's the file download response
            return $result;

        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    private function handleAdminActionException(Exception $exception)
    {
        if ($exception->getMessage() === 'Admin not found') {
            return $this->errorResponse(
                [],
                __('admin::app.admins.not-found'),
                404
            );
        }

        return $this->internalServerErrorResponse($exception);
    }

    private function internalServerErrorResponse(Exception $exception)
    {
        return $this->errorResponse(
            [$exception->getMessage() ?? ''],
            __('app.something-went-wrong'),
            500
        );
    }
}
