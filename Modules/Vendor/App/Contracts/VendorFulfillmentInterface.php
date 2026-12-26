<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Database\Query\Builder;

interface VendorFulfillmentInterface
{
    public function linkId(int $tenantId, int $vendorId): int;

    public function publicSchedule(int $tenantId, int $vendorId): array;

    public function settings(int $tenantId, int $linkId): array;

    public function replace(int $tenantId, int $linkId, array $data): array;

    public function unavailableReason(int $tenantId, int $vendorId, array $address): ?string;

    public function hasBranchRestrictions(int $tenantId, int $vendorId): bool;

    public function scopeLocations(\Illuminate\Database\Eloquent\Builder $locations, int|Builder $vendor, bool $stock = false): \Illuminate\Database\Eloquent\Builder;
}
