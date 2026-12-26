<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\DTOs\Lifecycle\WalletAccountStatusCommand;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Wallet reporting/reconciliation service (T039).
 */
interface WalletReportingServiceInterface
{
    /** Tenant liability by currency. */
    public function liability(int $tenantId, array $filters = []): array;

    /** Platform-wide aggregate overview. */
    public function platformOverview(array $filters = []): array;

    /**
     * List reconciliation cases for a tenant.
     *
     * @return array{items: array, pagination: array}
     */
    public function listCases(int $tenantId, array $filters = []): array;

    /** Show one reconciliation case. */
    public function showCase(int $tenantId, string $publicId): array;

    /** Resolve an open case with a note. */
    public function resolveCase(int $tenantId, string $publicId, string $resolutionNote, ?string $actorType = null, ?int $actorId = null, ?int $revision = null, ?string $key = null): array;

    /** Cross-tenant case queue (platform surface). */
    public function platformCases(array $filters = []): array;

    /** Show one case cross-tenant (platform surface). */
    public function showPlatformCase(string $publicId): array;

    /** Platform compliance freeze / unfreeze / close (used by Admin + Tenant). */
    public function freeze(WalletAccountStatusCommand $command): array;

    public function unfreeze(WalletAccountStatusCommand $command): array;

    public function beginClosing(WalletAccountStatusCommand $command): array;

    public function abortClosing(WalletAccountStatusCommand $command): array;

    public function close(WalletAccountStatusCommand $command): array;

    /** Queue a tenant-scoped export. */
    public function requestExport(int $tenantId, string $exportType, array $filters, ?string $actorType = null, ?int $actorId = null): array;

    /** Show one export. */
    public function showExport(int $tenantId, string $publicId): array;

    /** Download a completed export (rechecks tenant scope + permission). */
    public function downloadExport(int $tenantId, string $publicId): StreamedResponse;

    public function caseCommand(int $tenant, string $id, string $action, array $input, string $actorType, int $actorId): array;

    public function startRun(int $tenant, string $key): array;

    public function listRuns(?int $tenant, int $page = 1): array;

    public function assertRunVisible(?int $tenant, string $id): void;

    public function showRun(?int $tenant, string $id, int $page = 1): array;

    public function platformAccountTenant(string $account): int;
}
