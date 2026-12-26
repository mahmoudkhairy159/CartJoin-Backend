<?php

declare(strict_types=1);

namespace Modules\Area\App\Repositories;

use App\Support\AdminDropdown;
use Modules\Area\App\Contracts\CountryRepositoryInterface;
use Modules\Area\App\Models\Country;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

class CountryRepository extends CustomBaseRepository implements CountryRepositoryInterface
{
    public function model(): string
    {
        return Country::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function getAllActive(string $locale)
    {
        return $this->model
            ->select('countries.id', 'code', 'phone_code', 'currency_id', 'is_active', 'created_at', 'updated_at')
            ->with('currency')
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
                ->select('countries.id', 'code', 'phone_code', 'currency_id', 'is_active', 'created_at', 'updated_at')
                ->active()
                ->filter($filters)
                ->orderBy('created_at', 'asc'),
            $perPage
        );
    }

    public function toggleIsActive(int $id): bool
    {
        $country = $this->model->findOrFail($id);

        return $country->update(['is_active' => ! $country->is_active]);
    }
}
