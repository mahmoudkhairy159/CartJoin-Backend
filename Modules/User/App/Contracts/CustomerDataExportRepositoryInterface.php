<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface CustomerDataExportRepositoryInterface
{
    public function forCustomer(int $userId): Builder;
}
