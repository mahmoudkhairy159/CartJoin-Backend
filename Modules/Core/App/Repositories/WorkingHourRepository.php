<?php

declare(strict_types=1);

namespace Modules\Core\App\Repositories;

use Modules\Core\App\Models\WorkingHour;

class WorkingHourRepository
{
    public function model()
    {
        return WorkingHour::class;
    }
}
