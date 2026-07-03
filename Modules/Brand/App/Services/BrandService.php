<?php

declare(strict_types=1);

namespace Modules\Brand\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Brand\App\Contracts\BrandServiceInterface;
use Modules\Brand\App\Exports\BrandsExport;
use Modules\Brand\App\Repositories\BrandRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandService extends BaseService implements BrandServiceInterface
{
    public function __construct(
        protected BrandRepository $brandRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->brandRepository;
    }

    /**
     * Create a brand. Tenant identity is never trusted from the request body
     * for scoped guards — it is stamped from the authenticated user.
     */
    public function createOne(array $data): Model
    {
        if ($this->currentGuardIsAdmin()) {
            // Admin is global; the request must supply a validated tenant_id.
            return parent::createOne($data);
        }

        // Tenant/User/Vendor surface: strip any client-supplied tenant_id and stamp from guard.
        unset($data['tenant_id']);

        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;

        return parent::createOne($data);
    }

    public function toggleIsActive(int $id): bool
    {
        return $this->brandRepository->toggleIsActive($id);
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->brandRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('brand::app.export.no_brands_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new BrandsExport($filters, $chunkSize);
            $fileName = 'brands_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('brand::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Determine whether the active guard is the platform admin (global, unscoped).
     */
    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    /**
     * Resolve the tenant_id from the authenticated user on a scoped guard.
     */
    protected function resolvedTenantId(): ?int
    {
        foreach (['tenant-api', 'user-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }
}
