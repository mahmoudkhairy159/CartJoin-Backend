<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Modules\Order\App\Contracts\AdminOrderDropdownRepositoryInterface;
use Modules\Order\App\Contracts\AdminOrderDropdownServiceInterface;

final readonly class AdminOrderDropdownService implements AdminOrderDropdownServiceInterface
{
    public function __construct(private AdminOrderDropdownRepositoryInterface $repository) {}

    public function orders(array $query): LengthAwarePaginator
    {
        return $this->repository->orders(
            Arr::only($query, ['search', 'tenantId', 'vendorId', 'userId', 'currencyId', 'status', 'paymentStatus', 'dateRange']),
            ApiPagination::limit($query['per_page'] ?? null, 20),
            (int) ($query['page'] ?? 1),
        );
    }

    public function items(int $orderId, array $query): LengthAwarePaginator
    {
        $search = trim((string) ($query['search'] ?? ''));

        return $this->repository->items(
            $orderId,
            $search === '' ? null : $search,
            ApiPagination::limit($query['per_page'] ?? null, 50),
            (int) ($query['page'] ?? 1),
        );
    }
}
