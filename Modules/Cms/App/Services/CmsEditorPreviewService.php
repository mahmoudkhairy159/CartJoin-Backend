<?php

declare(strict_types=1);

namespace Modules\Cms\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Modules\Cms\App\Contracts\CmsEditorPreviewInterface;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;

final readonly class CmsEditorPreviewService implements CmsEditorPreviewInterface
{
    public function __construct(
        private TenantContextInterface $tenantContext,
        private StorefrontDesignServiceInterface $design,
        private CmsPageServiceInterface $pages,
        private ContentBlockServiceInterface $blocks,
        private NavigationMenuServiceInterface $menus,
    ) {}

    public function forTenant(string $kind, ?int $recordId): array
    {
        $tenant = $this->tenantContext->tenant() ?? throw new TenantNotResolvable;
        $tenantId = (int) $tenant->getKey();

        if ($recordId !== null && $this->recordTenant($kind, $recordId) !== $tenantId) {
            throw new TenantNotResolvable;
        }

        return $this->design->previewContext($tenantId, $tenant);
    }

    public function forAdmin(string $kind, int $recordId): array
    {
        // The CMS repositories use the existing audited central-access policy.
        $tenantId = $this->recordTenant($kind, $recordId);
        $tenant = $this->tenantContext->resolve($tenantId, Surface::PLATFORM_ADMIN);

        return $this->design->previewContext($tenantId, $tenant);
    }

    private function recordTenant(string $kind, int $recordId): int
    {
        $service = match ($kind) {
            'pages' => $this->pages,
            'content-blocks' => $this->blocks,
            'navigation-menus' => $this->menus,
        };

        return (int) $service->findOneById($recordId)->tenant_id;
    }
}
