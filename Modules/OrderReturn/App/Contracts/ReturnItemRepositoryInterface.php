<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\OrderReturn\App\Models\ReturnItem;

interface ReturnItemRepositoryInterface
{
    public function create(array $data): ReturnItem;

    public function update(array $data, $id): ReturnItem;

    public function ownedByVendor(int $returnRequestId, int $orderId, int $vendorId, int $tenantId): Collection;
}
