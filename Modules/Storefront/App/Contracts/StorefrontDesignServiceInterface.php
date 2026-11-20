<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Modules\Tenant\App\Models\Tenant;

interface StorefrontDesignServiceInterface
{
    public function editor(int $tenantId): array;

    public function published(int $tenantId): object;

    public function previewTenantKey(int $tenantId): string;

    /** @return array{preview_url: ?string, preview_tenant_key: string} */
    public function previewContext(int $tenantId, ?Tenant $tenant = null): array;

    public function saveDraft(int $tenantId, int $revision, array $design): array;

    public function publish(int $tenantId, int $revision): array;

    public function resetDraft(int $tenantId, int $revision): array;
}
