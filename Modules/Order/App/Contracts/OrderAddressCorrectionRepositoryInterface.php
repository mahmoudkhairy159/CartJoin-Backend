<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Order\App\Models\OrderAddressCorrection;

interface OrderAddressCorrectionRepositoryInterface
{
    public const ADDRESS_FIELDS = [
        'first_name', 'last_name', 'phone', 'address_line_1', 'address_line_2',
        'city', 'state', 'country', 'postal_code',
    ];

    public function latestCorrection(int $tenantId, int $orderId): ?OrderAddressCorrection;

    public function history(int $tenantId, int $orderId): Collection;

    public function byCommand(int $tenantId, int $orderId, string $commandId): ?OrderAddressCorrection;

    public function original(int $tenantId, int $orderId): ?array;

    public function record(array $attributes): OrderAddressCorrection;
}
