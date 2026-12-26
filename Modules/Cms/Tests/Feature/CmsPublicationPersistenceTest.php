<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\CmsPageRevision;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Support\CmsPublication;

final class CmsPublicationPersistenceTest extends CmsTestCase
{
    public function test_rejected_baseline_keeps_the_original_page_public(): void
    {
        $page = $this->createPage($this->tenantA->id, status: CmsPageStatus::PUBLISHED);
        $this->actingAs($this->tenantAdminA, 'tenant-api');

        $this->rejectPublication(CmsPageRevision::class, 'creating', fn () => $this->deleteJson('/api/tenant/v1/cms/pages/'.$page->id));

        $page->refresh();
        $this->assertTrue($page->isPubliclyVisible());
        $this->assertNull($page->draft_revision_id);
        $this->assertNull($page->published_revision);
        $this->assertFalse($page->revisions()->exists());
    }

    public function test_rejected_draft_deletion_does_not_invalidate_public_content(): void
    {
        $page = $this->createPage($this->tenantA->id);
        $this->actingAs($this->tenantAdminA, 'tenant-api');

        $this->rejectPublication(CmsPage::class, 'deleting', fn () => $this->deleteJson('/api/tenant/v1/cms/pages/'.$page->id));

        $this->assertSame(CmsPageStatus::DRAFT, $page->fresh()->status);
    }

    public function test_rejected_block_hold_does_not_signal_a_moderation_change(): void
    {
        $block = $this->createContentBlock($this->tenantA->id);
        $this->actingAs($this->platformAdmin, 'admin-api');

        $this->rejectPublication(ContentBlock::class, 'updating', fn () => $this->postJson('/api/admin/v1/cms/content-blocks/'.$block->id.'/moderate'));

        $this->assertNull($block->fresh()->moderation_held_at);
        $this->assertTrue((bool) $block->fresh()->is_active);
    }

    public function test_rejected_menu_release_keeps_the_hold_in_place(): void
    {
        $menu = $this->createMenu($this->tenantA->id);
        $this->actingAs($this->platformAdmin, 'admin-api');
        $this->postJson('/api/admin/v1/cms/navigation-menus/'.$menu->id.'/moderate', ['reason' => 'Under review'])->assertOk();

        $this->rejectPublication(NavigationMenu::class, 'updating', fn () => $this->postJson('/api/admin/v1/cms/navigation-menus/'.$menu->id.'/release'));

        $this->assertNotNull($menu->fresh()->moderation_held_at);
        $this->assertSame('Under review', $menu->fresh()->moderation_reason);
    }

    /** @param class-string<Model> $model */
    private function rejectPublication(string $model, string $event, callable $request): void
    {
        $publication = app(CmsPublication::class);
        $generation = $publication->generation($this->tenantA->id);
        $dispatcher = $model::getEventDispatcher();
        $model::setEventDispatcher(clone $dispatcher);
        $model::$event(static fn () => false);
        try {
            $response = $request();
        } finally {
            $model::setEventDispatcher($dispatcher);
        }

        $this->assertSame($generation, $publication->generation($this->tenantA->id));
        $response->assertServerError();
    }
}
