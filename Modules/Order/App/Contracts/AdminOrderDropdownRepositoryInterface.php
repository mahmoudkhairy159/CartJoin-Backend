<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface AdminOrderDropdownRepositoryInterface
{
    public function orders(array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function items(int $orderId, ?string $search, int $perPage, int $page): LengthAwarePaginator;
}
