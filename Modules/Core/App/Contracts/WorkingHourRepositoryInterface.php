<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

use Illuminate\Database\Eloquent\Model;

interface WorkingHourRepositoryInterface
{
    public function replace(Model $entity, array $workingDays): void;
}
