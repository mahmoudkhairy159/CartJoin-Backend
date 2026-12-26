<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Models\NavigationMenu;

interface CmsPublicationRepositoryInterface
{
    public function generation(int $tenantId): int;

    public function advanceGeneration(int $tenantId): void;

    public function lockSubject(CmsPage|ContentBlock|NavigationMenu $subject): CmsPage|ContentBlock|NavigationMenu;

    public function persistModeration(CmsPage|ContentBlock|NavigationMenu $subject): void;
}
