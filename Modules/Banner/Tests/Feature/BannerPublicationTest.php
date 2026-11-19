<?php

declare(strict_types=1);

namespace Modules\Banner\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Category\App\Models\Category;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

class BannerPublicationTest extends TestCase
{
    use RefreshDatabase;

    private const DESIGN = '/api/tenant/v1/storefront/design';

    private const BANNERS = '/api/tenant/v1/banners';

    private const PROMOS = 'data.banners.homepage_promo';

    private Tenant $tenant;

    private TenantAdmin $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'BANNER_PUBLICATION',
            'email' => 'banner-publication@example.test',
            'phone' => '+966500123780',
            'is_active' => 1,
        ]);
        $this->editor = TenantAdmin::create([
            'tenant_id' => $this->tenant->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenant->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Banner editor',
            'username' => 'banner-editor',
            'email' => 'banner-editor@example.test',
            'phone' => '+966500123781',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    public function test_future_draft_only_reaches_guest_after_revision_checked_publish_and_start(): void
    {
        $now = now()->startOfSecond();
        $this->travelTo($now);
        $this->actingAs($this->editor, 'tenant-api')->getJson(self::DESIGN)
            ->assertOk()->assertJsonPath('data.revision', 0);

        $this->postJson(self::BANNERS, $this->payload('Future promotion', [
            'starts_at' => $now->copy()->addMinute()->toISOString(),
            'ends_at' => $now->copy()->addMinutes(2)->toISOString(),
        ]))->assertCreated();

        $banner = Banner::withoutActiveScope()->where('tenant_id', $this->tenant->id)->sole();
        $this->getJson(self::BANNERS.'/'.$banner->id)->assertOk()
            ->assertJsonPath('data.schedule_state', 'draft');
        $workspace = $this->getJson(self::DESIGN)->assertOk()
            ->assertJsonPath('data.revision', 1)
            ->assertJsonPath('data.has_banner_changes', true)
            ->assertJsonPath('data.preview_banners.0.title', 'Future promotion')
            ->assertJsonPath('data.preview_banners.0.translations.ar.title', 'عرض المتجر');
        $this->home()->assertJsonPath(self::PROMOS, []);

        $this->actingAs($this->editor, 'tenant-api')->postJson(self::DESIGN.'/publish', ['revision' => 0])
            ->assertConflict();
        $this->postJson(self::DESIGN.'/publish', ['revision' => $workspace->json('data.revision')])
            ->assertOk()->assertJsonPath('data.has_banner_changes', false);
        $this->getJson(self::BANNERS.'/'.$banner->id)->assertOk()->assertJsonPath('data.schedule_state', 'scheduled');
        $this->home()->assertJsonPath(self::PROMOS, []);

        $this->travelTo($now->copy()->addMinute());
        $this->home()->assertJsonPath(self::PROMOS.'.0.title', 'Future promotion');
        $this->travelTo($now->copy()->addMinutes(2)->addSecond());
        $this->home()->assertJsonPath(self::PROMOS, []);
    }

    public function test_staged_edit_keeps_live_content_and_artwork_until_publish(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('banners/published.jpg', 'existing artwork');
        $banner = Banner::create([
            'tenant_id' => $this->tenant->id,
            'placement' => BannerPlacement::HOMEPAGE_PROMO,
            'is_active' => 1,
            'image' => 'banners/published.jpg',
            'en' => ['title' => 'Current promotion'],
        ]);

        $this->home()->assertJsonPath(self::PROMOS.'.0.title', 'Current promotion');
        $this->actingAs($this->editor, 'tenant-api')->post(self::BANNERS.'/'.$banner->id, $this->payload('Edited promotion', [
            '_method' => 'PUT',
            'is_active' => 0,
            'image' => UploadedFile::fake()->create('replacement.jpg', 8, 'image/jpeg'),
        ]), ['Accept' => 'application/json'])->assertOk();

        Storage::disk('s3')->assertExists('banners/published.jpg');
        $this->getJson(self::BANNERS.'/'.$banner->id)->assertOk()
            ->assertJsonPath('data.schedule_state', 'live')
            ->assertJsonPath('data.published_is_active', true)
            ->assertJsonPath('data.has_unpublished_changes', true);
        $this->home()->assertJsonPath(self::PROMOS.'.0.title', 'Current promotion');

        $revision = $this->actingAs($this->editor, 'tenant-api')->getJson(self::DESIGN)->json('data.revision');
        $this->postJson(self::DESIGN.'/publish', ['revision' => $revision])->assertOk();
        Storage::disk('s3')->assertMissing('banners/published.jpg');
        $this->home()->assertJsonPath(self::PROMOS, []);
    }

    public function test_permission_limited_editors_cannot_bypass_design_publication(): void
    {
        $this->editor->role->update([
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['banners.show', 'banners.create', 'banners.update', 'banners.destroy'],
        ]);
        $this->editor->unsetRelation('role');
        $live = Banner::create([
            'tenant_id' => $this->tenant->id,
            'placement' => BannerPlacement::HOMEPAGE_PROMO,
            'is_active' => 1,
            'en' => ['title' => 'Published title'],
        ]);

        $this->actingAs($this->editor, 'tenant-api')->postJson(self::BANNERS, $this->payload('New draft', ['draft' => false]))
            ->assertCreated();
        $draft = Banner::withoutActiveScope()->where('tenant_id', $this->tenant->id)->whereKeyNot($live->id)->sole();
        $this->getJson(self::BANNERS.'/'.$draft->id)->assertOk()->assertJsonPath('data.schedule_state', 'draft');
        $this->putJson(self::BANNERS.'/'.$live->id, $this->payload('Edited title', ['draft' => false]))->assertOk();
        $this->patchJson(self::BANNERS.'/'.$live->id.'/toggle-is-active')->assertForbidden()
            ->assertJsonPath('message', __('banner::app.banners.publish-permission-required'));
        $this->deleteJson(self::BANNERS.'/'.$live->id)->assertForbidden()
            ->assertJsonPath('message', __('banner::app.banners.publish-permission-required'));
        $this->postJson(self::DESIGN.'/publish', ['revision' => 2])->assertForbidden();
        $this->deleteJson(self::BANNERS.'/'.$draft->id)->assertOk();
        $this->home()->assertJsonPath(self::PROMOS.'.0.title', 'Published title');
    }

    public function test_publish_rejects_an_enabled_draft_whose_destination_is_no_longer_available(): void
    {
        $category = Category::create([
            'tenant_id' => $this->tenant->id,
            'is_active' => 1,
            'en' => ['name' => 'Linen', 'slug' => 'linen'],
        ]);
        $this->actingAs($this->editor, 'tenant-api')->postJson(self::BANNERS, $this->payload('Linen collection', [
            'destination_type' => 'category',
            'destination_id' => $category->id,
        ]))->assertCreated();
        $category->update(['is_active' => 0]);

        $banner = Banner::withoutActiveScope()->where('tenant_id', $this->tenant->id)->sole();
        $this->putJson(self::BANNERS.'/'.$banner->id, $this->payload('Updated linen collection', [
            'destination_type' => 'category',
            'destination_id' => $category->id,
        ]))->assertOk();
        $this->postJson(self::DESIGN.'/publish', ['revision' => 2])->assertUnprocessable()
            ->assertJsonValidationErrors(['banners.'.$banner->id.'.destination_id']);
        $this->getJson(self::DESIGN)->assertOk()
            ->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.has_banner_changes', true)
            ->assertJsonPath('data.preview_banners.0.title', 'Updated linen collection')
            ->assertJsonPath('data.preview_banners.0.link_url', null);
        $this->home()->assertJsonPath(self::PROMOS, []);
    }

    public function test_outer_rollback_removes_files_staged_inside_a_committed_savepoint(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('banners/published.jpg', 'existing artwork');
        $banner = Banner::create([
            'tenant_id' => $this->tenant->id,
            'placement' => BannerPlacement::HOMEPAGE_PROMO,
            'is_active' => 1,
            'image' => 'banners/published.jpg',
            'en' => ['title' => 'Current promotion'],
        ]);

        DB::beginTransaction();
        try {
            DB::transaction(fn () => $this->actingAs($this->editor, 'tenant-api')->post(self::BANNERS.'/'.$banner->id, $this->payload('Rolled back', [
                '_method' => 'PUT',
                'image' => UploadedFile::fake()->create('replacement.jpg', 8, 'image/jpeg'),
            ]), ['Accept' => 'application/json'])->assertOk());
            $this->assertCount(2, Storage::disk('s3')->allFiles('banners'));
        } finally {
            DB::rollBack();
        }

        $this->assertSame(['banners/published.jpg'], Storage::disk('s3')->allFiles('banners'));
        $this->getJson(self::DESIGN)->assertOk()->assertJsonPath('data.has_banner_changes', false);
        $this->home()->assertJsonPath(self::PROMOS.'.0.title', 'Current promotion');
    }

    public function test_schema_rollback_keeps_draft_content_out_of_legacy_live_fields(): void
    {
        $live = Banner::create([
            'tenant_id' => $this->tenant->id,
            'placement' => BannerPlacement::HOMEPAGE_PROMO,
            'is_active' => 1,
            'link_url' => '/shop?published=1',
            'en' => ['title' => 'Published title'],
        ]);
        $this->actingAs($this->editor, 'tenant-api')->postJson(self::BANNERS, $this->payload('New draft', []))
            ->assertCreated();
        $draft = Banner::withoutActiveScope()->where('tenant_id', $this->tenant->id)->whereKeyNot($live->id)->sole();
        $this->putJson(self::BANNERS.'/'.$live->id, $this->payload('Edited title', ['is_active' => 0]))->assertOk();

        $migration = require dirname(__DIR__, 2).'/Database/migrations/2026_11_19_180100_add_publication_to_banners_table.php';
        $migration->down();

        $this->assertDatabaseHas('banners', ['id' => $draft->id, 'is_active' => 0]);
        $this->assertDatabaseHas('banners', ['id' => $live->id, 'is_active' => 1, 'link_url' => '/shop?published=1']);
        $this->assertDatabaseHas('banner_translations', ['banner_id' => $live->id, 'locale' => 'en', 'title' => 'Published title']);
        $this->assertDatabaseMissing('banner_translations', ['banner_id' => $live->id, 'locale' => 'ar']);
    }

    private function home(): TestResponse
    {
        Auth::forgetGuards();

        return $this->getJson('/api/user/v1/storefront/home', ['X-Tenant-ID' => (string) $this->tenant->id])->assertOk();
    }

    private function payload(string $title, array $overrides): array
    {
        return array_replace([
            'draft' => 1,
            'placement' => BannerPlacement::HOMEPAGE_PROMO->value,
            'is_active' => 1,
            'link_url' => '/shop',
            'en' => ['title' => $title],
            'ar' => ['title' => 'عرض المتجر'],
        ], $overrides);
    }
}
