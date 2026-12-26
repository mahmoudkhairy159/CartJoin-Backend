<?php

declare(strict_types=1);

namespace Modules\Cms\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Cms\App\Contracts\CmsPublicationRepositoryInterface;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Models\NavigationMenu;

final class CmsPublicationRepository implements CmsPublicationRepositoryInterface
{
    public function generation(int $tenantId): int
    {
        return (int) DB::table('cms_publication_generations')
            ->where('tenant_id', $tenantId)
            ->useWritePdo()
            ->value('generation');
    }

    public function advanceGeneration(int $tenantId): void
    {
        DB::table('cms_publication_generations')->insertOrIgnore(['tenant_id' => $tenantId]);
        if (DB::table('cms_publication_generations')->where('tenant_id', $tenantId)->increment('generation') !== 1) {
            throw new \RuntimeException('CMS publication generation could not be advanced.');
        }
    }

    public function lockSubject(CmsPage|ContentBlock|NavigationMenu $subject): CmsPage|ContentBlock|NavigationMenu
    {
        return $subject->newQueryWithoutScopes()
            ->where('tenant_id', $subject->getAttribute('tenant_id'))
            ->whereKey($subject->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function persistModeration(CmsPage|ContentBlock|NavigationMenu $subject): void
    {
        if (! $subject->save()) {
            throw new \RuntimeException('CMS moderation change could not be saved.');
        }
    }
}
