<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Modules\Tenant\App\Models\TenantSetting;

interface TenantSettingServiceInterface
{
    /**
     * One tenant's settings row, cache-served. Null when the tenant has no
     * row — callers map that to 404, never to an implicit create.
     */
    public function findByTenantId(int $tenantId): ?TenantSetting;

    public function walletSpendLimitPercent(int $tenantId, bool $lock = false): int;

    /**
     * Update one tenant's settings and invalidate its cache entry.
     * Returns a per-key old/new diff for auditing (REQ-032-007), or null when
     * the tenant has no settings row.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array{old: mixed, new: mixed}>|null
     */
    public function update(int $tenantId, array $values, ?int $expectedRevision = null): ?array;

    /**
     * Create a tenant's settings row from platform defaults (REQ-032-003).
     * Idempotent — returns the existing row when one is already present.
     */
    public function provision(int $tenantId): TenantSetting;

    /**
     * Backfill every tenant that predates this module. Returns the number of
     * rows created.
     */
    public function backfillMissing(): int;

    /**
     * A portable snapshot of one tenant's registry-registered settings, for
     * onboarding a new tenant from an existing one. Null when the tenant has
     * no settings row.
     *
     * Contains only registered keys — never `id`, `tenant_id`, timestamps,
     * audit columns, or the unregistered `logo`/`favicon` file columns, so the
     * payload cannot carry one tenant's identity or assets into another.
     *
     * @return array{version: int, exported_at: string, source_tenant_id: int, settings: array<string, mixed>}|null
     */
    public function export(int $tenantId): ?array;

    /**
     * Apply an exported settings payload to a tenant (REQ-032-009).
     *
     * Returns the same old/new diff shape as update(), or null when the target
     * tenant has no settings row.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, array{old: mixed, new: mixed}>|null
     */
    public function import(int $tenantId, array $settings): ?array;
}
