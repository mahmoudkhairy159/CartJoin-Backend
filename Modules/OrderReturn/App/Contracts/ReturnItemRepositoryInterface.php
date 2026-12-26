<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Models\ReturnItem;
use Modules\OrderReturn\App\Models\ReturnRequest;

interface ReturnItemRepositoryInterface
{
    public function create(array $data): ReturnItem;

    public function update(array $data, $id): ReturnItem;

    public function ownedByVendor(int $returnRequestId, int $orderId, int $vendorId, int $tenantId): Collection;

    public function orderLines(Order $order, bool $products = false): Collection;

    public function legacyDeliveryTime(Order $order): ?string;

    public function intakeLines(ReturnRequest $return, bool $receivedOnly = false, bool $lock = false): Collection;
}
