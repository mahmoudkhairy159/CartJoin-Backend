<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Faqs\App\Contracts\FaqCategoryServiceInterface;
use Modules\Faqs\App\Exports\FaqCategoriesExport;
use Modules\Faqs\App\Repositories\FaqCategoryRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FaqCategoryService extends BaseService implements FaqCategoryServiceInterface
{
    public function __construct(
        protected FaqCategoryRepository $faqCategoryRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->faqCategoryRepository;
    }

    /**
     * Create a FAQ category. Tenant identity is never trusted from the request
     * body for scoped guards — it is stamped from the authenticated user.
     */
    public function createOne(array $data): Model
    {
        if ($this->currentGuardIsAdmin()) {
            return parent::createOne($data);
        }

        unset($data['tenant_id']);

        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;

        return parent::createOne($data);
    }

    /**
     * Update a FAQ category. Tenant identity is immutable for scoped guards —
     * strip client-supplied tenant_id to prevent cross-tenant injection.
     */
    public function updateOne(array $data, int $id): bool
    {
        if (! $this->currentGuardIsAdmin()) {
            unset($data['tenant_id']);
        }

        return parent::updateOne($data, $id);
    }

    /**
     * Find a single FAQ category scoped to a specific tenant.
     * Delegates to the repository-scoped lookup so the tenant filter is
     * structural at the SQL level, not an ad hoc comparison.
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = []): Model
    {
        return $this->faqCategoryRepository->findOneByIdForTenant($id, $tenantId, $with);
    }

    public function toggleIsActive(int $id, ?int $tenantId = null): bool
    {
        return $this->faqCategoryRepository->toggleIsActive($id, $tenantId);
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->faqCategoryRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('faqs::app.export.no_faq_categories_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new FaqCategoriesExport($filters, $chunkSize);
            $fileName = 'faq_categories_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('faqs::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    /**
     * Resolve the tenant_id from the authenticated user on a scoped guard.
     *
     * vendor-api is intentionally excluded: VendorAdmin has no tenant_id column,
     * so looping it would stamp 0. The vendor surface is read-only and resolves
     * its tenant via ResolveVendorTenantMiddleware + X-Tenant-ID.
     */
    protected function resolvedTenantId(): ?int
    {
        foreach (['tenant-api', 'user-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }
}
