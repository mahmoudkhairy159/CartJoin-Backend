<?php

declare(strict_types=1);

namespace Modules\Search\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Search\App\Models\SearchQueryLog;

class SearchQueryLogRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return SearchQueryLog::class;
    }
}
