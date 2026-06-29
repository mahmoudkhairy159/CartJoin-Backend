<?php

declare(strict_types=1);

namespace Modules\Currency\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Currency\App\Models\Currency;

class CurrencyRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Currency::class;
    }

    /**
     * Currency has no uploaded file fields; opt out of the base repository's
     * automatic file-field handling on create/update/delete.
     */
    public function fileFields(): array
    {
        return [];
    }

    public function findByCode(string $code): ?Currency
    {
        return $this->model->where('code', $code)->first();
    }

    public function activate(int $id): bool
    {
        $currency = $this->model->findOrFail($id);

        return $currency->update(['is_active' => 1]);
    }

    public function deactivate(int $id): bool
    {
        $currency = $this->model->findOrFail($id);

        return $currency->update(['is_active' => 0]);
    }
}
