<?php

declare(strict_types=1);

namespace Modules\Area\App\Repositories;

use App\Support\AdminDropdown;
use App\Types\CacheKeysType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Modules\Area\App\Models\State;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

class StateRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return State::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function queryForExport(array $filters = []): Builder
    {
        return $this->model
            ->with('translations', 'country.translations')
            ->select('id', 'country_id', 'code', 'is_active', 'created_at', 'updated_at')
            ->filter($filters)
            ->orderBy('id', 'asc');
    }

    public function getStatesCountForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    public function getCachedActiveStatesByCountryId(int $countryId)
    {
        return Cache::remember(CacheKeysType::statesCacheKey($countryId), now()->addDays(5), function () use ($countryId) {
            return $this->getActiveStatesByCountryId($countryId)->get();
        });
    }

    public function getActiveStatesByCountryId(int $countryId): Builder
    {
        return $this->model
            ->select('id', 'country_id', 'code', 'is_active', 'created_at', 'updated_at')
            ->where('country_id', $countryId)
            ->where('is_active', 1)
            ->orderBy('created_at', 'asc');
    }

    public function getStatesByCountryId(int $countryId): Builder
    {
        return $this->model
            ->select('id', 'country_id', 'code', 'is_active', 'created_at', 'updated_at')
            ->where('country_id', $countryId)
            ->filter(request()->all())
            ->orderBy('created_at', 'asc');
    }

    public function listForDropdown(array $filters = [], ?int $perPage = null)
    {
        return AdminDropdown::resolve(
            $this->model
                ->select('id', 'country_id', 'code', 'is_active', 'created_at', 'updated_at')
                ->filter($filters)
                ->orderBy('created_at', 'asc'),
            $perPage
        );
    }

    public function toggleIsActive(int $id): bool
    {
        $state = $this->model->findOrFail($id);

        return $state->update(['is_active' => ! $state->is_active]);
    }
}
