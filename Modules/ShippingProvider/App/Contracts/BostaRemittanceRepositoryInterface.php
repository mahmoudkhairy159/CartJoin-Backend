<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\ShippingProvider\App\Models\BostaRemittanceLine;

interface BostaRemittanceRepositoryInterface
{
    public function list(int $tenantId, int $perPage, ?int $lineId = null): LengthAwarePaginator;

    public function bindingExists(int $tenantId, int $bindingId, bool $lock = false): bool;

    public function bindings(int $tenantId): array;

    public function lockedLine(int $tenantId, int $id): BostaRemittanceLine;

    public function bySource(int $tenantId, int $bindingId, array $row): ?BostaRemittanceLine;

    public function bookings(BostaRemittanceLine $line): Collection;

    public function bookingsForTracking(int $tenantId, int $bindingId, string $tracking): Collection;

    public function lockTenant(int $tenantId): void;

    public function saveLine(BostaRemittanceLine $line): BostaRemittanceLine;

    public function existingMatch(int $tenantId, int $bookingId): bool;

    public function existingStatementAllocation(int $tenantId, int $bindingId, int $bookingId): bool;
}
