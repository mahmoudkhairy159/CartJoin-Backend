<?php

declare(strict_types=1);

namespace Modules\Area\App\Repositories;

use App\Support\AdminDropdown;
use App\Types\CacheKeysType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Modules\Area\App\Models\City;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

class CityRepository extends CustomBaseRepository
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

    public function getCitiesCountForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    public function getCachedActiveCitiesByCountryId(int $countryId)
    {
        return Cache::remember(CacheKeysType::citiesCacheKey($countryId), now()->addDays(5), function () use ($countryId) {
            return $this->getActiveCitiesByCountryId($countryId)->get();
        });
    }

    public function getActiveCitiesByCountryId(int $countryId): Builder
    {
        return $this->model
            ->select('id', 'state_id', 'country_id', 'longitude', 'latitude', 'is_active', 'created_at', 'updated_at')
            ->where('country_id', $countryId)
            ->where('is_active', 1)
            ->orderBy('created_at', 'asc');
    }

    public function getActiveCitiesByStateId(int $stateId): Builder
    {
        return $this->model
            ->select('id', 'state_id', 'country_id', 'longitude', 'latitude', 'is_active', 'created_at', 'updated_at')
            ->where('state_id', $stateId)
            ->where('is_active', 1)
            ->orderBy('created_at', 'asc');
    }

    public function getCitiesByCountryId(int $countryId): Builder
    {
        return $this->model
            ->select('id', 'state_id', 'country_id', 'longitude', 'latitude', 'is_active', 'created_at', 'updated_at')
            ->where('country_id', $countryId)
            ->filter(request()->all())
            ->orderBy('created_at', 'asc');
    }

    public function getCitiesByStateId(int $stateId): Builder
    {
        return $this->model
            ->select('id', 'state_id', 'country_id', 'longitude', 'latitude', 'is_active', 'created_at', 'updated_at')
            ->where('state_id', $stateId)
            ->filter(request()->all())
            ->orderBy('created_at', 'asc');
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
