<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\User\App\Models\CustomerDuplicateCase;

interface CustomerDuplicateCaseRepositoryInterface
{
    public function openCase(int $first, int $second): CustomerDuplicateCase;

    public function inventory(int $userId): array;

    public function overlappingReviews(int $first, int $second): int;

    public function unresolvedObligations(int $userId): array;
}
