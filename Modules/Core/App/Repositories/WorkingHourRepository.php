<?php

namespace Modules\Core\App\Repositories;

use Modules\Core\App\Models\WorkingHour;

class WorkingHourRepository
{
    public function model()
    {
        return WorkingHour::class;
    }
}
