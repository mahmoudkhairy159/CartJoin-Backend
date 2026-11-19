<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\OrderAddressCorrectionRepositoryInterface;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderAddressCorrection;

final class OrderAddressCorrectionRepository extends CustomBaseRepository implements OrderAddressCorrectionRepositoryInterface
{
    public const ADDRESS_FIELDS = [
        'first_name', 'last_name', 'phone', 'address_line_1', 'address_line_2',
        'city', 'state', 'country', 'postal_code',
    ];

    public function model(): string
    {
        return OrderAddressCorrection::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function corrections(int $tenantId, int $orderId): Builder
    {
        return OrderAddressCorrection::query()->where('tenant_id', $tenantId)->where('order_id', $orderId);
    }

    public function original(int $tenantId, int $orderId): ?array
    {
        return OrderAddress::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('type', OrderAddressTypeCode::SHIPPING->value)
            ->oldest('id')->first(self::ADDRESS_FIELDS)?->only(self::ADDRESS_FIELDS);
    }

    public function record(array $attributes): OrderAddressCorrection
    {
        return OrderAddressCorrection::query()->create($attributes);
    }
}
