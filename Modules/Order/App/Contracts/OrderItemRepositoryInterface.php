<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Order\App\Models\Order;

interface OrderItemRepositoryInterface
{
    public function forStock(Order $order): Collection;

    public function forAmendment(Order $order): Collection;

    public function requireLine(Order $order, int $id): void;

    public function lockForReplacement(Order $order, array $ids): Collection;
}
