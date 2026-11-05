<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Modules\SettlementPayout\App\Models\Settlement;

interface SettlementRepositoryInterface
{
    public function findScoped(int $tenantId, int $id, array $with = []): ?Settlement;

    public function findScopedForVendor(int $tenantId, int $vendorId, int $id, array $with = []): ?Settlement;

    public function lockScoped(int $tenantId, int $id): ?Settlement;

    public function findLastClosed(int $tenantId, int $vendorId, int $currencyId): ?Settlement;

    public function listScoped(int $tenantId, array $filters = [], int $perPage = 15, array $with = []);

    public function listScopedForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = []);

    public function listAll(array $filters = [], int $perPage = 15, array $with = []);

    public function findForAdmin(int $id, array $with = []): ?Settlement;
}
