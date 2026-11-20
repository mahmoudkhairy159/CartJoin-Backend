<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

interface CmsEditorPreviewInterface
{
    public const PERMISSIONS = [
        'pages' => 'cms-pages',
        'content-blocks' => 'content-blocks',
        'navigation-menus' => 'navigation-menus',
    ];

    /** @return array{preview_url: ?string, preview_tenant_key: string} */
    public function forTenant(string $kind, ?int $recordId): array;

    /** @return array{preview_url: ?string, preview_tenant_key: string} */
    public function forAdmin(string $kind, int $recordId): array;
}
