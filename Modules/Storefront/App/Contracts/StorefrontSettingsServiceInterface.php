<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Modules\Storefront\App\Models\StorefrontSettings;

/**
 * Storefront-wide configuration for one tenant (REQ-073-001 / 002).
 *
 * Every method takes an explicit `$tenantId` that its caller resolved from
 * context (guard claim or validated X-Tenant-ID header). The service uses this
 * identity for storage and uses the authenticated actor only for audit attribution.
 */
interface StorefrontSettingsServiceInterface
{
    /**
     * Get the tenant's settings row, upserting a default row on first access.
     */
    public function get(int $tenantId): StorefrontSettings;

    public function editorSettings(int $tenantId): StorefrontSettings;

    public function guestCheckoutPreference(int $tenantId): ?bool;

    /**
     * Update the tenant's settings. A `tenant_id` in `$data` is never honoured.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, int $tenantId, ?int $expectedRevision = null): StorefrontSettings;
}
