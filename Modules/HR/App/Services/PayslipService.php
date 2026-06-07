<?php

namespace Modules\HR\App\Services;

use App\Traits\UploadFileTrait;
use Modules\HR\App\Contracts\PayslipServiceInterface;
use Modules\HR\App\Models\Payslip;
use Modules\HR\App\Repositories\PayslipRepository;
use Illuminate\Support\Str;
use Modules\HR\App\Enums\AttachmentTypeEnum;

class PayslipService implements PayslipServiceInterface
{
    use UploadFileTrait;
    public function __construct(
        protected PayslipRepository $payslipRepository,
    ) {
        $this->model = new Payslip();
    }

    protected Payslip $model;

    public function list(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->payslipRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }
    public function listByDriverId(int $driverId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->payslipRepository
            ->getAllByDriverId($driverId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    public function create(array $data)
    {
        if (request()->hasFile('attachment')) {
            $data['attachment'] = $this->uploadFile(request()->file('attachment'), Payslip::FILES_DIRECTORY);
            $data['attachment_type'] = request()->file('attachment')->getClientOriginalExtension() == 'pdf' ? AttachmentTypeEnum::PDF : AttachmentTypeEnum::IMAGE;
        }
        $payslip = $this->payslipRepository->createOne($data);
        return $payslip;
    }

    public function find(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        return $this->payslipRepository->getOneById($id, $with, $selected, $withCount);
    }

    public function update(int $id, array $data)
    {
        $model = $this->model->findOrFail($id);
        if (request()->hasFile('attachment')) {
            if ($model->attachment) {
                $this->deleteFile($model->attachment);
            }
            $data['attachment'] = $this->uploadFile(request()->file('attachment'), Payslip::FILES_DIRECTORY);
            $data['attachment_type'] = request()->file('attachment')->getClientOriginalExtension() == 'pdf' ? AttachmentTypeEnum::PDF : AttachmentTypeEnum::IMAGE;
        }

        return $this->payslipRepository->updateOne($data, $id);
    }

    public function delete(int $id)
    {
        return $this->payslipRepository->deleteOne($id);
    }







    /**
     * Export payslips directly and return file download
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|array
     */
    public function exportPayslips(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->payslipRepository->getPayslipsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('hr::app.export.no_payslips_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new \Modules\HR\App\Exports\PayslipsExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'payslips_export_' . now()->format('Y_m_d_H_i_s') . '.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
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
