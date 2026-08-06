<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Modules\Wallet\App\Models\WalletExport;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * WalletExport repository (T032).
 */
final class WalletExportRepository extends TenantScopedRepository
{
    public function model(): string
    {
        return WalletExport::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletExport
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var WalletExport|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }
}
