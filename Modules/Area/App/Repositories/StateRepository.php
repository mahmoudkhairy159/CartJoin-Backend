<?php

declare(strict_types=1);

namespace Modules\Area\App\Repositories;

use App\Support\AdminDropdown;
use Illuminate\Database\Eloquent\Builder;
use Modules\Area\App\Contracts\StateRepositoryInterface;
use Modules\Area\App\Models\State;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

class StateRepository extends CustomBaseRepository implements StateRepositoryInterface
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
