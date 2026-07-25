<?php

declare(strict_types=1);

namespace Modules\Area\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Implemented by geography services whose records hang off a State (City only,
 * today). Kept separate from ScopedByCountryInterface so State — which is
 * country-scoped but not state-scoped — can implement one without the other.
 */
interface ScopedByStateInterface
{
    public function getByStateId(int $stateId, array $filters = [], array $with = [], int $perPage = 15): LengthAwarePaginator;
}
