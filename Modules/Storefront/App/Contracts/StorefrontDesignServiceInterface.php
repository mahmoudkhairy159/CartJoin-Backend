<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\Storefront\App\Enums\StorefrontPublicationScope;
use Modules\Tenant\App\Models\Tenant;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface StorefrontDesignServiceInterface
{
    public function editor(int $tenantId): array;

    public function published(int $tenantId): object;

    public function previewTenantKey(int $tenantId): string;

    /** @return array{preview_url: ?string, preview_tenant_key: string} */
    public function previewContext(int $tenantId, ?Tenant $tenant = null): array;

    public function saveDraft(int $tenantId, int $revision, array $design): array;

    /** @return array{url: string} */
    public function uploadAsset(int $tenantId, string $asset, UploadedFile $file): array;

    public function publish(int $tenantId, int $revision): array;

    public function resetDraft(int $tenantId, int $revision): array;

    public function homeEditor(int $tenantId): array;

    public function saveHomeDraft(int $tenantId, int $revision, array $homeConfig): array;

    public function previewHomeDraft(int $tenantId, int $revision): array;

    public function publishHome(int $tenantId, int $revision): array;

    public function revisions(int $tenantId, StorefrontPublicationScope $scope): array;

    public function restoreRevision(int $tenantId, int $revision, int $publicationId, StorefrontPublicationScope $scope): array;

    public function assetResponse(int $tenant, string $asset, string $file): StreamedResponse;
}
