<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Database\Eloquent\Model;

interface ReviewCustomerDispositionInterface
{
    public function erase(int $customerId, Model $actor): void;

    public function merge(int $sourceId, int $survivorId, Model $actor): void;
}
