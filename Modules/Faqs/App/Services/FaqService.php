<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Faqs\App\Contracts\FaqServiceInterface;
use Modules\Faqs\App\Exports\FaqsExport;
use Modules\Faqs\App\Repositories\FaqRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FaqService extends BaseService implements FaqServiceInterface
{
    public function __construct(
        protected FaqRepository $faqRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->faqRepository;
    }

    /**
     * Create a FAQ. Tenant identity is never trusted from the request body
     * for scoped guards — it is stamped from the authenticated user.
     */
    public function createOne(array $data): Model
    {
        if ($this->currentGuardIsAdmin()) {
            // Admin is global; the request must supply a validated tenant_id.
            return parent::createOne($data);
        }

        // Tenant/User surface: strip any client-supplied tenant_id and stamp from guard.
        unset($data['tenant_id']);

        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;

        return parent::createOne($data);
    }

    /**
     * Update a FAQ. Tenant identity is immutable for scoped guards —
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
     * Find a single FAQ scoped to a specific tenant.
     * Delegates to the repository-scoped lookup so the tenant filter is
     * structural at the SQL level, not an ad hoc comparison.
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = []): Model
    {
        return $this->faqRepository->findOneByIdForTenant($id, $tenantId, $with);
    }

    public function toggleIsActive(int $id, ?int $tenantId = null): bool
    {
        return $this->faqRepository->toggleIsActive($id, $tenantId);
    }

    public function reorder(array $orderedIds): void
    {
        $this->faqRepository->reorder($orderedIds);
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->faqRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('faqs::app.export.no_faqs_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new FaqsExport($filters, $chunkSize);
            $fileName = 'faqs_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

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

    /**
     * Determine whether the active guard is the platform admin (global, unscoped).
     */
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
