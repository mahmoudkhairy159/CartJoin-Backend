<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Modules\Core\App\Enums\QueueOperationStatus;

interface QueueOperationServiceInterface
{
    public function list(?string $queue, ?QueueOperationStatus $status): CursorPaginator;
}
