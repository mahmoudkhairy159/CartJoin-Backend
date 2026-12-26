<?php

declare(strict_types=1);

namespace Modules\Currency\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Currency\App\Contracts\CurrencyRepositoryInterface;
use Modules\Currency\App\Models\Currency;

class CurrencyRepository extends CustomBaseRepository implements CurrencyRepositoryInterface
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

    /**
     * Resolve a currency by preferred code, falling back to the first row by
     * id when the preferred code doesn't exist. No is_active filtering —
     * matches Cart's existing fallback semantics exactly (research.md R3:
     * introducing an is_active filter here would be a scope-creeping behavior
     * change, not part of this architecture-compliance audit).
     *
     * Returns null only when the table is entirely empty.
     */
    public function findDefault(string $preferredCode): ?Currency
    {
        $currencies = Currency::withoutActiveScope();

        return (clone $currencies)->where('code', $preferredCode)->first()
            ?? $currencies->orderBy('id')->first();
    }

    public function findActivePayable(?int $preferredId, string $fallbackCode): ?Currency
    {
        return Currency::query()->where('is_active', 1)
            ->orderByRaw('CASE WHEN id = ? THEN 0 WHEN code = ? THEN 1 ELSE 2 END', [$preferredId, $fallbackCode])
            ->orderBy('id')
            ->first();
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
