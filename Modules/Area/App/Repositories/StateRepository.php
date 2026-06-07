<?php

namespace Modules\Area\App\Repositories;

use App\Support\AdminDropdown;
use App\Traits\SoftDeletableTrait;
use App\Types\CacheKeysType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Area\App\Models\State;
use Prettus\Repository\Eloquent\BaseRepository;

class StateRepository extends BaseRepository
{
    use SoftDeletableTrait;

    public $retrievedData = [
        'id',
        'country_id',
        'code',
        'status',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function model()
    {
        return State::class;
    }

    public function getAll()
    {
        return $this->model
            ->with('country')
            ->select($this->retrievedData)
            ->filter(request()->all())
            ->orderBy('created_at', 'asc');
    }

    public function queryForExport(array $filters = [])
    {
        return $this->model
            ->with('translations', 'country.translations')
            ->select($this->retrievedData)
            ->filter($filters)
            ->orderBy('id', 'asc');
    }

    public function getStatesCountForExport(array $filters = []): int
    {
        return $this->model
            ->newQuery()
            ->filter($filters)
            ->count();
    }

    public function getCachedActiveStatesByCountryId($country_id)
    {
        return Cache::remember(CacheKeysType::statesCacheKey($country_id), now()->addDays(5), function () use ($country_id) {
            return $this->getActiveStatesByCountryId($country_id);
        });
    }

    public function getStatesByCountryId($country_id)
    {
        return $this->model
            ->select($this->retrievedData)
            ->where('country_id', $country_id)
            ->filter(request()->all())
            ->orderBy('created_at', 'asc');
    }

    public function listForDropdown(array $filters = [], ?int $perPage = null)
    {
        return AdminDropdown::resolve(
            $this->model
                ->select($this->retrievedData)
                ->filter($filters)
                ->orderBy('created_at', 'asc'),
            $perPage
        );
    }

    public function getActiveStatesByCountryId($country_id)
    {
        return $this->model
            ->select($this->retrievedData)
            ->where('country_id', $country_id)
            ->active()
            ->filter(request()->all())
            ->orderBy('created_at', 'asc');
    }

    public function restore(int $id)
    {
        try {
            DB::beginTransaction();
            $model = $this->model->withTrashed()->findOrFail($id);
            $restored = $model->restore();
            DB::commit();

            return $model;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
    }
}
