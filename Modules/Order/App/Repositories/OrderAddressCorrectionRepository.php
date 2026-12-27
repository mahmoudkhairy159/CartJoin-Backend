<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\OrderAddressCorrectionRepositoryInterface;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderAddressCorrection;

final class OrderAddressCorrectionRepository extends CustomBaseRepository implements OrderAddressCorrectionRepositoryInterface
{
    public function model(): string
    {
        return OrderAddressCorrection::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function latestCorrection(int $tenantId, int $orderId): ?OrderAddressCorrection
    {
        return $this->corrections($tenantId, $orderId)->latest('revision')->first();
    }

    public function history(int $tenantId, int $orderId): Collection
    {
        return $this->corrections($tenantId, $orderId)->latest('revision')->limit(50)->get();
    }

    public function byCommand(int $tenantId, int $orderId, string $commandId): ?OrderAddressCorrection
    {
        return $this->corrections($tenantId, $orderId)->where('command_id', $commandId)->first();
    }

    private function corrections(int $tenantId, int $orderId): Builder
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
        return $this->requireStored(OrderAddressCorrection::query()->create($attributes));
    }
}
