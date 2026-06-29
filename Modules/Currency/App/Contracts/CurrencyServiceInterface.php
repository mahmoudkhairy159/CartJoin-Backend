<?php

declare(strict_types=1);

namespace Modules\Currency\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface CurrencyServiceInterface extends BaseServiceInterface
{
    /**
     * Find a currency by its ISO 4217 code.
     *
     * @throws \Exception when the currency is not found.
     */
    public function findByCode(string $code);

    /**
     * Mark a currency as active (usable by tenants and new financial records).
     *
     * @throws \Exception when the currency is not found.
     */
    public function activate(int $id): bool;

    /**
     * Soft-deactivate a currency. Existing records are untouched; only new
     * usage is prevented (Constitution: currency rows are never hard-deleted).
     *
     * @throws \Exception when the currency is not found.
     */
    public function deactivate(int $id): bool;

    /**
     * Paginated, light-weight listing for admin dropdown pickers.
     */
    public function listDropdown(array $filters = [], array $with = [], array $selected = [], int $perPage = 10, array $withCount = []): LengthAwarePaginator;
}
