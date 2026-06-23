<?php

namespace Modules\Tenant\App\Services;

use App\Traits\UploadFileTrait;
use Maatwebsite\Excel\Excel;
use Modules\Core\App\Services\WorkingHoursService;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Exports\TenantBranchesExport;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\Tenant\App\Repositories\TenantBranchRepository;

class TenantBranchService implements TenantBranchServiceInterface
{
    use UploadFileTrait;

    public function __construct(
        protected TenantBranchRepository $tenantBranchRepository,
        protected WorkingHoursService $workingHoursService,
    ) {
        $this->model = new TenantBranch;
    }

    protected TenantBranch $model;

    public function list(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->tenantBranchRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    public function create(array $data)
    {
        return $this->tenantBranchRepository->create($data);
    }

    public function find(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        return $this->tenantBranchRepository->getOneById($id, $with, $selected, $withCount);
    }

    public function update(int $id, array $data)
    {
        return $this->tenantBranchRepository->update($data, $id);
    }

    public function delete(int $id)
    {
        return $this->tenantBranchRepository->delete($id);
    }

    public function getByTenantId(int $tenant_id, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->tenantBranchRepository
            ->getByTenantId($tenant_id, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    public function exportTenantBranches(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->tenantBranchRepository->getTenantBranchesCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('tenant::app.export.no_tenant_branches_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new TenantBranchesExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'tenant_admins_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
