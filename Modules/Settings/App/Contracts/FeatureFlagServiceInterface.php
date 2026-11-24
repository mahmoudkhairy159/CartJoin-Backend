<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** @deprecated Retained for legacy flag archive compatibility. */
interface FeatureFlagServiceInterface
{
    /**
     * Page of platform-wide and tenant flag rows.
     */
    public function list(string $search = '', int $perPage = 20): LengthAwarePaginator;

    public function counts(string $search = ''): array;
}
