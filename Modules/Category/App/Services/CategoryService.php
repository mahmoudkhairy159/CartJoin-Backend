<?php

declare(strict_types=1);

namespace Modules\Category\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Category\App\Contracts\CategoryServiceInterface;
use Modules\Category\App\Exports\CategoriesExport;
use Modules\Category\App\Repositories\CategoryRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CategoryService extends BaseService implements CategoryServiceInterface
{
    public function __construct(
        protected CategoryRepository $categoryRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->categoryRepository;
    }

    /**
     * Create a category. Tenant identity is never trusted from the request
     * body for scoped guards — it is stamped from the authenticated user.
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

    public function updateOne(array $data, int $id): bool
    {
        if (! $this->currentGuardIsAdmin()) {
            // Tenant identity is immutable for scoped guards.
            unset($data['tenant_id']);
        }

        return parent::updateOne($data, $id);
    }

    public function toggleIsActive(int $id, ?int $tenantId = null): bool
    {
        return $this->categoryRepository->toggleIsActive($id, $tenantId);
    }

    /**
     * Find a single category scoped to a specific tenant.
     *
     * Cross-tenant requests throw ModelNotFoundException (→ 404).
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model
    {
        return $this->categoryRepository->findOneByIdForTenant($id, $tenantId, $with, $selected, $withCount);
    }

    public function getTree(int $tenantId, bool $activeOnly = true)
    {
        return $this->categoryRepository->getTree($tenantId, $activeOnly);
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->categoryRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('category::app.export.no_categories_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new CategoriesExport($filters, $chunkSize);
            $fileName = 'categories_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('category::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    /**
     * Resolve the authenticated tenant id from any scoped guard.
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
