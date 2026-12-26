<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Modules\User\App\Models\CustomerDuplicateCase;
use Modules\User\App\Models\User;

interface CustomerAccountDispositionRepositoryInterface
{
    public function customer(int $id): User;

    public function duplicateCase(int $id): CustomerDuplicateCase;

    public function mergeRetainedRecords(int $sourceId, int $survivorId): void;

    public function eraseProfile(User $user): void;

    public function saveCase(CustomerDuplicateCase $case): void;
}
