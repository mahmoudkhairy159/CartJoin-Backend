<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\Models\WalletExport;

interface WalletExportRepositoryInterface
{
    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletExport;

    public function recordExport(int $tenantId, array $attributes): WalletExport;

    public function latestRunId(int $tenantId, int $throughId, \DateTimeInterface $cutoff): ?string;

    public function hasDailySnapshot(int $tenantId, string $date): bool;

    public function claim(WalletExport $export, string $token, string $disk): void;

    public function heartbeat(int $tenantId, int $exportId, string $token): bool;

    public function complete(int $tenantId, int $exportId, string $token, array $metadata): bool;

    public function failAttempt(int $tenantId, int $exportId, string $token, bool $final): void;

    public function staleExports(int $tenantId): iterable;

    public function expiredExports(int $tenantId): iterable;

    public function expire(int $tenantId, int $exportId): void;

    public function ledgerRows(int $tenantId, array $filters, \DateTimeInterface $cutoff, array $columns): iterable;
}
