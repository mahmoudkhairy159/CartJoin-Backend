<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Settings\App\Models\SettingRevisionHead;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Models\StorefrontDesign;
use Modules\Storefront\App\Models\StorefrontDesignPublication;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class StorefrontPublicationTest extends TestCase
{
    use RefreshDatabase;

    private const HOME = '/api/tenant/v1/storefront/home-config';

    private const DESIGN = '/api/tenant/v1/storefront/design';

    private const PUBLIC_HOME = '/api/user/v1/storefront/home';

    private const PUBLIC_SETTINGS = '/api/user/v1/storefront/settings';

    #[TestWith([StorefrontDesign::class])]
    #[TestWith([StorefrontDesignPublication::class])]
    public function test_refused_storefront_publication_preserves_the_previous_live_site(string $model): void
    {
        $tenant = Tenant::factory()->create();
        $this->seedPresentation($tenant);
        $model::saving(static fn () => false);
        try {
            $tenant->run(fn () => app(StorefrontDesignServiceInterface::class)->publish($tenant->id, 0));
            self::fail('Publishing cannot skip the design or its revision history.');
        } catch (\RuntimeException $error) {
            self::assertSame(class_basename($model).' write was rejected.', $error->getMessage());
        }
        self::assertSame(0, StorefrontDesign::sole()->revision);
        self::assertSame('Current store', StorefrontDesign::sole()->published['site_name']);
        self::assertSame(0, StorefrontDesignPublication::count());
    }

    #[TestWith([StorefrontSettings::class])]
    #[TestWith([StorefrontDesign::class])]
    #[TestWith([SettingRevisionHead::class])]
    public function test_refused_storefront_footer_or_revision_rolls_back_live_settings(string $model): void
    {
        $tenant = Tenant::factory()->create();
        $this->seedPresentation($tenant);
        $model::updating(static fn () => false);
        try {
            app(StorefrontSettingsServiceInterface::class)->update([
                'announcement_bar_text' => 'Updated notice', 'footer_copyright_text' => 'Updated footer',
            ], $tenant->id);
            self::fail('Both settings changes must persist with the revision.');
        } catch (\RuntimeException $error) {
            self::assertSame(class_basename($model).' write was rejected.', $error->getMessage());
        }
        self::assertSame('Legacy notice', StorefrontSettings::sole()->announcement_bar_text);
        self::assertSame(0, StorefrontDesign::sole()->revision);
        self::assertArrayNotHasKey('footer', StorefrontDesign::sole()->draft);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'settings.revised', 'tenant_id' => $tenant->id]);
    }

    public function test_home_uses_a_separate_permission_and_restores_the_previous_presentation_only_on_publish(): void
    {
        $tenant = Tenant::factory()->create();
        $this->seedPresentation($tenant);
        $layoutEditor = $this->editor($tenant, 'storefront.home.manage');
        $designer = $this->editor($tenant, 'storefront.settings.manage');
        $layout = ['sections' => [
            ['type' => 'featured_products', 'label' => 'Featured', 'labels' => ['ar' => 'منتجات مختارة'], 'limit' => 12],
            ['type' => 'banner_placement', 'placement' => 'homepage_promo'],
        ]];
        $english = $this->storeHeaders($tenant, 'en');
        $arabic = $this->storeHeaders($tenant, 'ar');

        $this->actingAs($layoutEditor, 'tenant-api')->getJson(self::HOME.'/editor')
            ->assertOk()->assertJsonPath('data.home_config.sections.0.label', 'Legacy authored layout')
            ->assertJsonPath('data.published_home_config', null)->assertJsonPath('data.revision', 0);
        $this->putJson(self::HOME.'/draft', ['revision' => 0, 'home_config' => $layout])
            ->assertOk()->assertJsonPath('data.revision', 1);
        $this->getJson(self::HOME.'/preview?revision=1', ['Accept-Language' => 'ar'])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.uses_custom_layout', true)
            ->assertJsonPath('data.sections.0.label', 'منتجات مختارة');
        $this->getJson(self::HOME.'/preview?revision=0')->assertConflict();
        $this->postJson(self::DESIGN.'/publish', ['revision' => 1])->assertForbidden();
        $this->getJson(self::PUBLIC_HOME, $arabic)->assertOk()->assertJsonPath('data.uses_custom_layout', false);

        $this->actingAs($designer, 'tenant-api')->postJson(self::HOME.'/publish', ['revision' => 1])->assertForbidden();
        $this->getJson(self::DESIGN)->assertOk()->assertJsonMissingPath('data.draft.home_config');
        $this->putJson(self::DESIGN, ['revision' => 1, 'design' => ['site_name' => 'New theme']])->assertOk();
        $this->postJson(self::DESIGN.'/publish', ['revision' => 2])->assertOk()->assertJsonPath('data.revision', 3);
        $this->getJson(self::PUBLIC_HOME, $english)->assertOk()
            ->assertJsonPath('data.settings.design.site_name', 'New theme')
            ->assertJsonPath('data.settings.branding.logo_url', 'https://assets.example.test/live-logo.png')
            ->assertJsonPath('data.uses_custom_layout', false);

        $this->actingAs($layoutEditor, 'tenant-api')->postJson(self::HOME.'/publish', ['revision' => 2])->assertConflict();
        $this->postJson(self::HOME.'/publish', ['revision' => 3])->assertOk()
            ->assertJsonPath('data.published_home_config', $layout)
            ->assertJsonPath('data.revision', 4);
        $this->getJson(self::PUBLIC_HOME, $arabic)->assertOk()
            ->assertJsonPath('data.uses_custom_layout', true)
            ->assertJsonPath('data.sections.0.label', 'منتجات مختارة');
        $this->getJson(self::PUBLIC_HOME, $english)->assertOk()->assertJsonPath('data.sections.0.label', 'Featured');

        $history = $this->getJson(self::HOME.'/revisions')->assertOk()
            ->assertJsonPath('data.0.scope', 'home')
            ->assertJsonPath('data.0.actor_id', $layoutEditor->id)
            ->assertJsonPath('data.1.scope', 'baseline');
        $baseline = $history->json('data.1.id');
        $this->postJson(self::HOME.'/revisions/'.$baseline.'/restore', ['revision' => 4])
            ->assertOk()->assertJsonPath('data.home_config.sections', [])
            ->assertJsonPath('data.published_home_config', $layout);
        $this->getJson(self::PUBLIC_HOME, $english)->assertOk()->assertJsonPath('data.uses_custom_layout', true);
        $this->postJson(self::HOME.'/publish', ['revision' => 5])->assertOk();
        $this->getJson(self::PUBLIC_HOME, $english)->assertOk()
            ->assertJsonPath('data.uses_custom_layout', false)
            ->assertJsonPath('data.settings.design.site_name', 'New theme');
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'storefront.home.draft_restored']);

        $other = Tenant::factory()->create();
        $this->actingAs($this->editor($other, 'storefront.home.manage'), 'tenant-api')
            ->postJson(self::HOME.'/revisions/'.$baseline.'/restore', ['revision' => 0])->assertNotFound();
    }

    public function test_announcement_translations_and_design_restore_take_effect_only_when_published(): void
    {
        $tenant = Tenant::factory()->create();
        $this->seedPresentation($tenant);
        $designer = $this->editor($tenant, 'storefront.settings.manage');
        $arabic = $this->storeHeaders($tenant, 'ar');
        $english = $this->storeHeaders($tenant, 'en');
        $this->actingAs($designer, 'tenant-api')->putJson(self::DESIGN, [
            'revision' => 0,
            'design' => ['site_name' => 'Updated name', 'announcement_text' => ['en' => 'New arrivals', 'ar' => 'وصل حديثًا']],
        ])->assertOk()->assertJsonPath('data.revision', 1);
        $this->getJson(self::PUBLIC_SETTINGS, $arabic)->assertOk()
            ->assertJsonPath('data.announcement_bar.text', 'Legacy notice')
            ->assertJsonPath('data.design.site_name', 'Current store');

        $this->postJson(self::DESIGN.'/publish', ['revision' => 1])->assertOk();
        $this->getJson(self::PUBLIC_HOME, $arabic)->assertOk()
            ->assertJsonPath('data.settings.announcement_bar.text', 'وصل حديثًا')
            ->assertJsonPath('data.settings.announcement_bar.fallback_text', 'Legacy notice');
        $this->getJson(self::PUBLIC_SETTINGS, $english)->assertOk()
            ->assertJsonPath('data.announcement_bar.text', 'New arrivals')
            ->assertJsonPath('data.announcement_bar.fallback_text', 'Legacy notice');

        $baseline = $this->getJson(self::DESIGN.'/revisions')->assertOk()
            ->assertJsonPath('data.0.scope', 'design')
            ->assertJsonPath('data.1.scope', 'baseline')->json('data.1.id');
        $this->postJson(self::DESIGN.'/revisions/'.$baseline.'/restore', ['revision' => 2])->assertOk()
            ->assertJsonPath('data.draft.site_name', 'Current store')
            ->assertJsonPath('data.published.site_name', 'Updated name');
        $this->postJson(self::DESIGN.'/publish', ['revision' => 3])->assertOk();
        $this->getJson(self::PUBLIC_SETTINGS, $arabic)->assertOk()
            ->assertJsonPath('data.announcement_bar.text', 'Legacy notice')
            ->assertJsonPath('data.design.site_name', 'Current store');
    }

    public function test_footer_settings_stay_in_the_draft_until_published_and_restore_the_previous_footer(): void
    {
        $tenant = Tenant::factory()->create();
        $this->seedPresentation($tenant);
        app(StorefrontSettingsServiceInterface::class)->get($tenant->id)->update([
            'footer_copyright_text' => 'Original footer',
            'social_links' => ['instagram' => 'https://example.test/original'],
        ]);
        $headers = $this->storeHeaders($tenant, 'en');
        $this->actingAs($this->editor($tenant, 'storefront.settings.manage'), 'tenant-api')
            ->putJson('/api/tenant/v1/storefront/settings', [
                'footer_copyright_text' => 'New footer',
                'social_links' => null,
            ])->assertOk()->assertJsonPath('data.footer_copyright_text', 'New footer');
        $this->getJson(self::DESIGN)->assertOk()->assertJsonPath('data.draft.footer.footer_copyright_text', 'New footer');
        $this->getJson(self::PUBLIC_SETTINGS, $headers)->assertOk()
            ->assertJsonPath('data.footer_copyright_text', 'Original footer')
            ->assertJsonPath('data.social_links.instagram', 'https://example.test/original');
        $this->postJson(self::DESIGN.'/publish', ['revision' => 0])->assertConflict();
        $this->postJson(self::DESIGN.'/publish', ['revision' => 1])->assertOk();
        $this->getJson(self::PUBLIC_SETTINGS, $headers)->assertOk()
            ->assertJsonPath('data.footer_copyright_text', 'New footer')
            ->assertJsonPath('data.social_links', null);

        $baseline = $this->getJson(self::DESIGN.'/revisions')->assertOk()->json('data.1.id');
        $this->postJson(self::DESIGN.'/revisions/'.$baseline.'/restore', ['revision' => 2])->assertOk();
        $this->getJson(self::PUBLIC_SETTINGS, $headers)->assertOk()->assertJsonPath('data.footer_copyright_text', 'New footer');
        $this->postJson(self::DESIGN.'/publish', ['revision' => 3])->assertOk();
        $this->getJson(self::PUBLIC_SETTINGS, $headers)->assertOk()
            ->assertJsonPath('data.footer_copyright_text', 'Original footer')
            ->assertJsonPath('data.social_links.instagram', 'https://example.test/original');
    }

    public function test_publication_migration_captures_existing_presentation_without_enabling_legacy_layout(): void
    {
        $tenant = Tenant::factory()->create();
        $this->seedPresentation($tenant);
        $migration = require base_path('Modules/Storefront/Database/migrations/2026_11_24_030000_create_storefront_design_publications_table.php');
        $migration->down();
        $migration->up();

        $baseline = StorefrontDesignPublication::query()->where('tenant_id', $tenant->id)->sole();
        $this->assertSame('Current store', $baseline->snapshot['design']['site_name']);
        $this->assertSame('https://assets.example.test/live-logo.png', $baseline->snapshot['legacy']['logo']);
        $this->assertSame('Legacy authored layout', $baseline->snapshot['legacy']['home_config']['sections'][0]['label']);
        $this->getJson(self::PUBLIC_HOME, $this->storeHeaders($tenant, 'en'))->assertOk()
            ->assertJsonPath('data.uses_custom_layout', false);
    }

    public function test_legacy_layout_writes_advance_the_editor_revision_and_keep_their_audit_record(): void
    {
        $tenant = Tenant::factory()->create();
        $this->seedPresentation($tenant);
        $editor = $this->editor($tenant, 'storefront.home.manage');
        $layout = ['sections' => [['type' => 'featured_products', 'label' => 'Saved by the older editor']]];

        $this->actingAs($editor, 'tenant-api')->getJson(self::HOME.'/editor')->assertOk()->assertJsonPath('data.revision', 0);
        $this->putJson(self::HOME, ['home_config' => $layout])->assertOk()->assertJsonPath('data.home_config', $layout);
        $this->postJson(self::HOME.'/publish', ['revision' => 0])->assertConflict();
        $this->getJson(self::HOME.'/editor')->assertOk()
            ->assertJsonPath('data.revision', 1)
            ->assertJsonPath('data.home_config', $layout);
        $this->putJson(self::HOME, ['home_config' => $layout])->assertOk();
        $this->getJson(self::HOME.'/editor')->assertOk()->assertJsonPath('data.revision', 1);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'settings.revised']);
        $this->getJson(self::PUBLIC_HOME, $this->storeHeaders($tenant, 'en'))->assertOk()
            ->assertJsonPath('data.uses_custom_layout', false);
    }

    private function seedPresentation(Tenant $tenant): void
    {
        app(StorefrontSettingsServiceInterface::class)->get($tenant->id)->update([
            'logo' => 'https://assets.example.test/live-logo.png',
            'announcement_bar_enabled' => true,
            'announcement_bar_text' => 'Legacy notice',
            'home_config' => ['sections' => [['type' => 'featured_products', 'label' => 'Legacy authored layout']]],
        ]);
        StorefrontDesign::query()->create([
            'tenant_id' => $tenant->id,
            'revision' => 0,
            'draft' => ['site_name' => 'Preexisting working draft'],
            'published' => ['site_name' => 'Current store'],
        ]);
    }

    private function editor(Tenant $tenant, string $permission): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => [$permission],
        ]);

        return TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
    }

    private function storeHeaders(Tenant $tenant, string $locale): array
    {
        return ['X-Tenant-ID' => (string) $tenant->id, 'Accept-Language' => $locale];
    }
}
