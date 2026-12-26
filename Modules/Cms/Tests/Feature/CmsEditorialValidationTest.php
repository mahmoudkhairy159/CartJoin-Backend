<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Feature;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

final class CmsEditorialValidationTest extends CmsTestCase
{
    public static function revisionActions(): iterable
    {
        foreach (['content-blocks', 'navigation-menus'] as $entity) {
            yield "$entity publish" => [$entity, 'publish'];
            yield "$entity restore" => [$entity, 'revisions/1/restore'];
        }
    }

    #[DataProvider('revisionActions')]
    public function test_permissions_and_ownership_precede_revision_validation(string $entity, string $action): void
    {
        $record = $entity === 'content-blocks'
            ? $this->createContentBlock($this->tenantB->id)
            : $this->createMenu($this->tenantB->id);
        $url = "/api/tenant/v1/cms/$entity/$record->id/$action";

        $this->actingAs($this->deniedTenantAdmin($this->tenantA), 'tenant-api')
            ->postJson($url)->assertForbidden();
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson($url, ['tenant_id' => $this->tenantB->id])->assertNotFound();
        $this->actingAs($this->tenantAdminB, 'tenant-api');
        $this->assertEditorialError($this->postJson($url), 'revision');
        $this->assertEditorialError($this->postJson($url, ['revision' => -1]), 'revision');
    }

    public function test_moderation_preserves_the_page_and_editorial_validation_responses(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api');
        $invalid = ['reason' => str_repeat('x', 1001)];
        foreach (['moderate', 'release'] as $action) {
            $this->assertPageError($this->postJson("/api/admin/v1/cms/pages/1/$action", $invalid), 'reason');
            foreach (['content-blocks', 'navigation-menus'] as $entity) {
                $this->assertEditorialError($this->postJson("/api/admin/v1/cms/$entity/1/$action", $invalid), 'reason');
            }
        }
        $this->assertPageError($this->getJson('/api/admin/v1/cms/pages/1/preview?locale=fr'), 'locale');
    }

    public function test_block_and_menu_restores_use_the_route_revision_and_require_the_current_version(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $records = [
            'content-blocks' => $this->createContentBlock($this->tenantA->id),
            'navigation-menus' => $this->createMenu($this->tenantA->id),
        ];
        foreach ($records as $entity => $record) {
            $url = "/api/tenant/v1/cms/$entity/$record->id";
            $this->postJson($url.'/publish', ['revision' => '0'])->assertOk();
            $version = $this->getJson($url.'/revisions')->assertOk()->json('data.0');
            $restore = $url.'/revisions/'.$version['id'].'/restore';
            $this->postJson($restore, ['revision' => $version['revision'], 'revisionId' => 999])->assertOk();
            $this->postJson($restore, ['revision' => $version['revision']])->assertConflict();
        }
    }

    public function test_admin_moderation_keeps_localized_messages_and_allows_a_null_release_reason(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')->withHeader('Accept-Language', 'ar');
        $records = [
            'pages' => $this->createPage($this->tenantB->id),
            'content-blocks' => $this->createContentBlock($this->tenantB->id),
            'navigation-menus' => $this->createMenu($this->tenantB->id),
        ];
        foreach ($records as $entity => $record) {
            $url = "/api/admin/v1/cms/$entity/$record->id";
            $key = $entity === 'pages' ? 'cms-pages' : $entity;
            $this->postJson($url.'/moderate', ['reason' => 'مراجعة'])->assertOk()
                ->assertJsonPath('message', __("cms::app.$key.moderated-successfully", [], 'ar'));
            $this->assertSame('مراجعة', $record->fresh()->moderation_reason);
            $this->postJson($url.'/release', ['reason' => null])->assertOk();
            $this->assertNull($record->fresh()->moderation_held_at);
        }
    }

    public function test_preview_checks_kind_and_record_id_on_the_correct_surface(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $this->assertEditorialError($this->getJson('/api/tenant/v1/cms/editor-preview?kind=unknown'), 'kind');
        $this->assertEditorialError($this->getJson('/api/tenant/v1/cms/editor-preview?kind=pages&id=0'), 'id');

        $this->actingAs($this->platformAdmin, 'admin-api');
        $this->assertEditorialError($this->getJson('/api/admin/v1/cms/editor-preview?kind=pages&central=0'), 'id');
    }

    public function test_block_preview_and_journal_reject_invalid_lists_and_unknown_placement_fields(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $preview = '/api/tenant/v1/cms/content-blocks/preview-list';
        $this->assertEditorialError($this->getJson($preview.'?locale=fr'), 'locale');
        $this->getJson($preview.'?ids[]=1&ids[]=1')->assertUnprocessable()
            ->assertJsonValidationErrors(['ids.0', 'ids.1']);

        $journal = '/api/tenant/v1/cms/content-block-placements/journal';
        $this->assertEditorialError($this->putJson($journal, []), 'blocks');
        $this->putJson($journal, ['blocks' => [['block_id' => 1, 'tenant_id' => $this->tenantB->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('blocks.0');
        $this->putJson($journal, ['blocks' => []])->assertOk();
    }

    private function assertPageError(TestResponse $response, string $field): void
    {
        $response->assertUnprocessable()->assertJsonValidationErrors($field)->assertExactJson([
            'message' => $response->json("errors.$field.0"),
            'errors' => [$field => [$response->json("errors.$field.0")]],
        ]);
    }

    private function assertEditorialError(TestResponse $response, string $field): void
    {
        $response->assertUnprocessable()->assertJsonValidationErrors($field)->assertExactJson([
            'message' => $response->json("errors.$field.0"),
            'success' => false,
            'statusCode' => 422,
            'errors' => [$field => [$response->json("errors.$field.0")]],
        ]);
    }
}
