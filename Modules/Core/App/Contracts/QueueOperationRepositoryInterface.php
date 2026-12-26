<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Modules\Core\App\Enums\QueueOperationStatus;

interface QueueOperationRepositoryInterface
{
    public function record(string $uuid, string $kind, string $connection, string $queue, QueueOperationStatus $status, int $attempt, ?string $reference): void;

    public function latestOperations(?string $queue, ?QueueOperationStatus $status): CursorPaginator;
}
