<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface AdminOrderDropdownServiceInterface
{
    public function orders(array $query): LengthAwarePaginator;

    public function items(int $orderId, array $query): LengthAwarePaginator;
}
