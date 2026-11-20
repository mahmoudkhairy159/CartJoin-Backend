<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Models\SeoMetaOverride;
use Modules\Tenant\App\Models\TenantSetting;

class CmsPageEditorialWorkflowTest extends CmsTestCase
{
    public function test_share_preview_rejects_non_loopback_http_origins(): void
    {
        config(['storefront.preview_origins' => [$this->tenantA->id => 'http://store.example.test']]);
        $page = $this->createPage($this->tenantA->id);
        $url = "/api/tenant/v1/cms/pages/{$page->id}/preview-link";
        $this->actingAs($this->tenantAdminA, 'tenant-api')->postJson($url, [])->assertUnprocessable();

        config(['storefront.preview_origins' => [$this->tenantA->id => 'http://localhost:4200/']]);
        $response = $this->postJson($url, [])->assertOk();
        $this->assertStringStartsWith('http://localhost:4200/preview/cms/', $response->json('data.url'));
    }

    public function test_preview_grant_is_pinned_private_and_tenant_scoped(): void
    {
        config([
            'storefront.preview_origins' => [$this->tenantA->id => 'https://a.example.test'],
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        ]);
        $page = $this->createPage($this->tenantA->id, 'shipping');
        $base = "/api/tenant/v1/cms/pages/{$page->id}";
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson($base, ['revision' => 0, 'en' => ['content' => '<p>Draft one</p>']])->assertOk();
        $link = $this->postJson($base.'/preview-link', ['revision' => 1])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->json('data.url');
        $token = basename($link);
        $this->putJson($base, ['revision' => 1, 'en' => ['content' => '<p>Draft two</p>']])->assertOk();
        $this->putJson($base, ['revision' => 1, 'en' => ['content' => 'Stale']])->assertConflict();
        $pageView = app(CmsPageServiceInterface::class)->resolvePreview($this->tenantA->id, $token);
        $this->assertSame('<p>Draft one</p>', $pageView?->content);
        $this->assertNull(app(CmsPageServiceInterface::class)->resolvePreview($this->tenantB->id, $token));
        $this->travel(16)->minutes();
        $this->assertNull(app(CmsPageServiceInterface::class)->resolvePreview($this->tenantA->id, $token));
        $this->travelBack();
    }

    public function test_scheduled_publication_keeps_a_newer_draft_and_history(): void
    {
        $page = $this->createPage($this->tenantA->id, 'shipping', CmsPageStatus::PUBLISHED);
        $base = "/api/tenant/v1/cms/pages/{$page->id}";
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson($base, ['en' => ['content' => '<p>Scheduled</p>']])->assertOk();
        $this->postJson($base.'/schedule', ['scheduled_at' => now()->addMinutes(3)->toJSON(), 'revision' => 1])
            ->assertOk()->assertJsonPath('data.scheduled_revision', 1);
        $this->putJson($base, ['en' => ['content' => '<p>Later draft</p>']])->assertOk();
        $this->travel(4)->minutes();
        app(TenantContextInterface::class)->run($this->tenantA, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK,
            fn () => app(CmsPageServiceInterface::class)->publishDue($this->tenantA->id));
        $this->getJson($base)->assertOk()->assertJsonPath('data.content', '<p>Later draft</p>')
            ->assertJsonPath('data.has_unpublished_changes', true)->assertJsonPath('data.scheduled_at', null);
        $this->guest($this->tenantA->id)->getJson('/api/user/v1/cms/pages/shipping')
            ->assertOk()->assertJsonPath('data.content', '<p>Scheduled</p>');
        $this->getJson($base.'/revisions')->assertOk()->assertJsonPath('data.0.is_published', true);
        $this->postJson($base.'/revisions/0/restore')->assertOk()->assertJsonPath('data.content', 'How we ship.');
        $this->travelBack();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('revokedPublisherStates')]
    public function test_scheduled_publication_rechecks_publisher_access(string $field): void
    {
        $page = $this->createPage($this->tenantA->id, 'shipping');
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/schedule", [
                'scheduled_at' => now()->addMinutes(3)->toJSON(),
            ])->assertOk();

        $this->tenantAdminA->forceFill([$field => $field === 'blocked' ? 1 : now()])->save();

        $this->travel(4)->minutes();
        app(TenantContextInterface::class)->run($this->tenantA, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK,
            fn () => app(CmsPageServiceInterface::class)->publishDue($this->tenantA->id));

        $page->refresh();
        $this->assertSame(CmsPageStatus::DRAFT, $page->status);
        $this->assertNull($page->scheduled_at);
        $this->assertSame('publication_failed', $page->schedule_error);
        $this->travelBack();
    }

    public static function revokedPublisherStates(): array
    {
        return ['blocked' => ['blocked'], 'deleted' => ['deleted_by_user_at']];
    }

    public function test_editor_time_is_converted_from_the_tenant_timezone(): void
    {
        TenantSetting::query()->updateOrInsert(['tenant_id' => $this->tenantA->id], ['timezone' => 'Asia/Riyadh']);
        $page = $this->createPage($this->tenantA->id, 'shipping');
        $local = now('Asia/Riyadh')->addMinutes(10)->format('Y-m-d\TH:i');
        $utc = Carbon::createFromFormat('!Y-m-d\TH:i', $local, 'Asia/Riyadh')->utc();
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson("/api/tenant/v1/cms/pages/{$page->id}/schedule", ['scheduled_local' => $local])
            ->assertOk()
            ->assertJsonPath('data.editor_timezone', 'Asia/Riyadh')
            ->assertJsonPath('data.scheduled_at', $utc->toIso8601String());
    }

    public function test_media_changes_are_private_until_publication_and_localized(): void
    {
        Storage::fake('s3')->buildTemporaryUrlsUsing(fn (string $path) => 'https://media.example.test/'.$path);
        $page = $this->createPage($this->tenantA->id, 'shipping', CmsPageStatus::PUBLISHED);
        $base = "/api/tenant/v1/cms/pages/{$page->id}";
        $this->actingAs($this->tenantAdminA, 'tenant-api')->post($base.'/media', [
            'file' => UploadedFile::fake()->image('delivery.jpg', 120, 90),
            'alt_text_en' => 'Delivery in English',
            'alt_text_ar' => 'التوصيل',
            'is_social' => 1,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.media.0.alt_text_ar', 'التوصيل');
        $this->guest($this->tenantA->id)->getJson('/api/user/v1/cms/pages/shipping')
            ->assertOk()->assertJsonCount(0, 'data.media');
        $this->postJson($base.'/publish')->assertOk();
        $this->withHeader('Accept-Language', 'ar')->getJson('/api/user/v1/cms/pages/shipping')
            ->assertOk()->assertJsonPath('data.media.0.alt_text', 'التوصيل')->assertJsonPath('data.media.0.width', 120)
            ->assertJsonPath('data.media.0.is_social', true)->assertJsonPath('data.content_locale', 'en');
    }

    public function test_localized_alias_is_routable_and_reserved_and_page_seo_is_exposed(): void
    {
        $page = $this->createPage($this->tenantA->id, 'shipping', CmsPageStatus::PUBLISHED, [
            'en' => ['title' => 'Shipping', 'slug' => 'shipping', 'content' => 'How we ship.'],
            'ar' => ['title' => 'الشحن', 'slug' => 'الشحن', 'content' => 'كيف نشحن.'],
        ]);
        SeoMetaOverride::create([
            'tenant_id' => $this->tenantA->id,
            'entity_type' => SeoEntityType::PAGE->value,
            'entity_id' => $page->id,
            'noindex' => 1,
        ]);
        $slug = rawurlencode('الشحن');
        $this->guest($this->tenantA->id)->withHeader('Accept-Language', 'ar')
            ->getJson('/api/user/v1/cms/pages/'.$slug)->assertOk()
            ->assertJsonPath('data.content_locale', 'ar')
            ->assertJsonPath('data.localized_paths.ar', '/page/'.$slug.'?lang=ar')
            ->assertJsonPath('data.seo.noindex', true);

        $this->actingAs($this->tenantAdminA, 'tenant-api')->postJson('/api/tenant/v1/cms/pages', [
            'slug' => 'الشحن',
            'en' => ['title' => 'Other page', 'slug' => 'other'],
            'ar' => ['title' => 'صفحة أخرى', 'slug' => 'صفحة-أخرى'],
        ])->assertUnprocessable()->assertJsonValidationErrors('slug');
    }
}
