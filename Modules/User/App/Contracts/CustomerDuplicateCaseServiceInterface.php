<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Database\Eloquent\Model;

interface CustomerDuplicateCaseServiceInterface
{
    public function preview(int $first, int $second, Model $actor): array;
}
