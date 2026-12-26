<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\FlashSale\App\Models\FlashSaleAllocation;
use Modules\FlashSale\App\Models\FlashSaleProduct;

interface FlashSaleAllocationRepositoryInterface
{
    public function inTenant(int $tenantId): Builder;

    public function heldInTenant(int $tenantId): Builder;

    public function lockTenant(int $tenantId): void;

    public function lockLiveEnrollment(int $tenantId, int $enrollmentId, int $variantId, DateTimeInterface $evaluatedAt): ?FlashSaleProduct;

    public function registeredBuyer(int $userId): bool;

    public function hold(array $attributes): void;

    public function capture(FlashSaleAllocation $allocation): void;

    public function campaignFacts(int $tenantId, int $campaignId, ?int $vendorId): array;

    public function matchesLine(FlashSaleAllocation $allocation, int $variantId): bool;
}
