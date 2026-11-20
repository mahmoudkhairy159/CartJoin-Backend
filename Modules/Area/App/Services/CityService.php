<?php

declare(strict_types=1);

namespace Modules\Area\App\Services;

use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Area\App\Contracts\CityServiceInterface;
use Modules\Area\App\Exports\CitiesExport;
use Modules\Area\App\Repositories\CityRepository;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CityService extends BaseService implements CityServiceInterface
{
    public function __construct(
        protected CityRepository $cityRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->cityRepository;
    }

    public function createOne(array $data): Model
    {
        $data['created_by'] = auth('admin-api')->id();

        return parent::createOne($data);
    }

    public function updateOne(array $data, int $id): bool
    {
        $data['updated_by'] = auth('admin-api')->id();

        return parent::updateOne($data, $id);
    }

    public function toggleIsActive(int $id): bool
    {
        return $this->cityRepository->toggleIsActive($id);
    }

    public function getByCountryId(int $countryId, array $filters = [], array $with = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->cityRepository
            ->getAll(['countryId' => $countryId, ...$filters], $with)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function getByStateId(int $stateId, array $filters = [], array $with = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->cityRepository
            ->getAll(['stateId' => $stateId, ...$filters], $with)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->cityRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('area::app.export.no_cities_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new CitiesExport($filters, $chunkSize);
            $fileName = 'cities_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('area::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
