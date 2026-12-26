<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Models\Order;

interface OrderReplacementRepositoryInterface
{
    public function copyAddresses(Order $original, Order $replacement, array $shipping): void;

    public function recordLine(Order $replacement, array $attributes): void;

    public function createReplacement(array $attributes): Order;
}
