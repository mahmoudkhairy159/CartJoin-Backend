<?php

declare(strict_types=1);

namespace Modules\Area\App\Repositories;

use App\Support\AdminDropdown;
use Illuminate\Database\Eloquent\Builder;
use Modules\Area\App\Contracts\CityRepositoryInterface;
use Modules\Area\App\Models\City;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

class CityRepository extends CustomBaseRepository implements CityRepositoryInterface
{
    public function model(): string
    {
        return City::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function queryForExport(array $filters = []): Builder
    {
        return $this->model
            ->with('translations', 'state.translations', 'country.translations')
            ->select('id', 'state_id', 'country_id', 'longitude', 'latitude', 'is_active', 'created_at', 'updated_at')
            ->filter($filters)
            ->orderBy('id', 'asc');
    }

    public function listForDropdown(array $filters = [], ?int $perPage = null)
    {
        return AdminDropdown::resolve(
            $this->model
                ->select('id', 'state_id', 'country_id', 'is_active', 'created_at', 'updated_at')
                ->filter($filters)
                ->orderBy('created_at', 'asc'),
            $perPage
        );
    }

    public function toggleIsActive(int $id): bool
    {
        $city = $this->model->findOrFail($id);

        return $city->update(['is_active' => ! $city->is_active]);
    }
}
