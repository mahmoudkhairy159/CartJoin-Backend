<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Order\App\Models\Order;
use Modules\Wallet\App\Models\OrderWalletPayment;

interface OrderWalletPaymentRepositoryInterface
{
    public function findForOrder(int $tenantId, int $orderId, bool $lock = false): ?OrderWalletPayment;

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?OrderWalletPayment;

    public function findByIdempotencyKey(int $tenantId, string $key, bool $lock = false): ?OrderWalletPayment;

    public function findBySourceEventKey(int $tenantId, string $key, bool $lock = false): ?OrderWalletPayment;

    public function reserve(int $tenantId, array $attributes): OrderWalletPayment;

    public function updatePayment(OrderWalletPayment $record, array $changes): void;

    public function legacyOrderItems(Order $order): Collection;

    public function orderedAllocations(OrderWalletPayment $payment): Collection;
}
