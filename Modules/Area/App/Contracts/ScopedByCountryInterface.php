<?php

declare(strict_types=1);

namespace Modules\Area\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Implemented by geography services whose records hang off a Country.
 *
 * Extracted so the shared read-only controllers can depend on the capability
 * rather than on a specific entity service (State and City both provide it).
 */
interface ScopedByCountryInterface
{
    public function getByCountryId(int $countryId, array $filters = [], array $with = [], int $perPage = 15): LengthAwarePaginator;
}
