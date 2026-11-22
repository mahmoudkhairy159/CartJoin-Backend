<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\User\App\Models\User;

interface CustomerAccountDispositionInterface
{
    public function erase(int $userId, Model $actor): void;

    public function proveMerge(User $customer, int $caseId, int $survivingId, string $password): void;

    public function merge(int $caseId, Model $actor): void;
}
