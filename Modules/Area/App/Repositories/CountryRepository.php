<?php

namespace Modules\Area\App\Repositories;

use App\Support\AdminDropdown;
use App\Traits\SoftDeletableTrait;
use Modules\Area\App\Models\Country;
use Prettus\Repository\Eloquent\BaseRepository;

class CountryRepository extends BaseRepository
{
    use SoftDeletableTrait;

    public $retrievedData = [
        'countries.id',
        'code',
        'phone_code',
        'status',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function model()
    {
        return Country::class;
    }

    public function getAll()
    {
        return $this->model
            ->select($this->retrievedData)
            ->filter(request()->all())
            ->orderBy('created_at', 'asc');
    }

    public function getAllActive($locale)
    {
        return $this->model
            ->select($this->retrievedData)
            ->active()
            ->join('country_translations', 'country_translations.country_id', '=', 'countries.id')
            ->where('country_translations.locale', $locale)
            ->orderBy('countries.created_at', 'asc')
            ->get();
    }

    public function listForDropdown(array $filters = [], ?int $perPage = null)
    {
        return AdminDropdown::resolve(
            $this->model
                ->select($this->retrievedData)
                ->active()
                ->filter($filters)
                ->orderBy('created_at', 'asc'),
            $perPage
        );
    }
}
