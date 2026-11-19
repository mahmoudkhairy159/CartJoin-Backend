<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Order\App\Models\OrderAddressCorrection;

interface OrderAddressCorrectionRepositoryInterface
{
    public function corrections(int $tenantId, int $orderId): Builder;

    public function original(int $tenantId, int $orderId): ?array;

    public function record(array $attributes): OrderAddressCorrection;
}
