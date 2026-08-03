<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Models\Order;

class OrderRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Order::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
