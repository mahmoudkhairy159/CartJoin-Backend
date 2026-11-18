<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

interface StorefrontDesignServiceInterface
{
    public function editor(int $tenantId): array;

    public function published(int $tenantId): object;

    public function previewTenantKey(int $tenantId): string;

    public function saveDraft(int $tenantId, int $revision, array $design): array;

    public function publish(int $tenantId, int $revision): array;

    public function resetDraft(int $tenantId, int $revision): array;
}
