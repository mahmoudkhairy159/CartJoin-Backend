<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Feature;

use Modules\Cms\App\Enums\ContentBlockType;

/**
 * REQ-043-002 — content block CRUD, per-tenant key uniqueness, and key +
 * locale resolution on the public surface, including cache invalidation.
 */
class ContentBlockControllerTest extends CmsTestCase
{
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'key' => 'footer_text',
            'type' => ContentBlockType::HTML->value,
            'is_active' => 1,
            'en' => ['content' => '<p>English footer</p>'],
            'ar' => ['content' => '<p>تذييل عربي</p>'],
        ], $overrides);
    }

    // --- Tenant CRUD ---

    public function test_tenant_store_creates_a_block_for_own_tenant(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/content-blocks', $this->validPayload())
            ->assertCreated();

        $this->assertDatabaseHas('content_blocks', [
            'tenant_id' => $this->tenantA->id,
            'key' => 'footer_text',
        ]);
        $this->assertDatabaseHas('content_block_translations', [
            'locale' => 'en',
            'content' => '<p>English footer</p>',
        ]);
    }

    public function test_tenant_store_ignores_body_tenant_id(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/content-blocks', $this->validPayload([
                'tenant_id' => $this->tenantB->id,
            ]))
            ->assertCreated();

        $this->assertDatabaseMissing('content_blocks', ['tenant_id' => $this->tenantB->id]);
    }

    public function test_tenant_index_lists_only_own_blocks(): void
    {
        $this->createContentBlock($this->tenantA->id, 'own_block');
        $this->createContentBlock($this->tenantB->id, 'foreign_block');

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/cms/content-blocks')
            ->assertOk();

        $keys = array_column($response->json('data.data'), 'key');

        $this->assertContains('own_block', $keys);
        $this->assertNotContains('foreign_block', $keys);
    }

    public function test_tenant_update_updates_own_block(): void
    {
        $block = $this->createContentBlock($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/content-blocks/{$block->id}", [
                'en' => ['content' => 'Updated footer'],
            ])
            ->assertOk();

        $this->assertDatabaseHas('content_block_translations', ['content' => 'Updated footer']);
    }

    public function test_tenant_destroy_deletes_own_block(): void
    {
        $block = $this->createContentBlock($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/cms/content-blocks/{$block->id}")
            ->assertOk();

        $this->assertDatabaseMissing('content_blocks', ['id' => $block->id]);
    }

    public function test_tenant_toggle_is_active_flips_the_flag(): void
    {
        $block = $this->createContentBlock($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/cms/content-blocks/{$block->id}/toggle-is-active")
            ->assertOk();

        $this->assertEquals(0, $block->fresh()->is_active);
    }

    // --- Tenant isolation ---

    public function test_tenant_cannot_show_another_tenants_block(): void
    {
        $block = $this->createContentBlock($this->tenantB->id, 'foreign_block');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson("/api/tenant/v1/cms/content-blocks/{$block->id}")
            ->assertNotFound();
    }

    public function test_tenant_cannot_delete_another_tenants_block(): void
    {
        $block = $this->createContentBlock($this->tenantB->id, 'foreign_block');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/cms/content-blocks/{$block->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('content_blocks', ['id' => $block->id]);
    }

    // --- Key uniqueness ---

    public function test_key_must_be_unique_within_a_tenant(): void
    {
        $this->createContentBlock($this->tenantA->id, 'footer_text');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/content-blocks', $this->validPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['key']);
    }

    public function test_same_key_is_allowed_across_different_tenants(): void
    {
        $this->createContentBlock($this->tenantB->id, 'footer_text');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/content-blocks', $this->validPayload())
            ->assertCreated();
    }

    public function test_store_rejects_a_non_snake_case_key(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/content-blocks', $this->validPayload([
                'key' => 'Footer Text!',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['key']);
    }

    public function test_store_rejects_an_unknown_type(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/content-blocks', $this->validPayload([
                'type' => 99,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type']);
    }

    // --- Public key + locale resolution (REQ-043-002) ---

    public function test_guest_reads_a_block_by_key_in_the_requested_locale(): void
    {
        $this->createContentBlock($this->tenantA->id, 'footer_text', [
            'en' => ['content' => 'English footer'],
            'ar' => ['content' => 'تذييل عربي'],
        ]);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertOk()
            ->assertJsonPath('data.content', 'English footer');

        $this->guest($this->tenantA->id)
            ->withHeader('Accept-Language', 'ar')
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertOk()
            ->assertJsonPath('data.content', 'تذييل عربي');
    }

    public function test_guest_cannot_read_an_inactive_block(): void
    {
        $this->createContentBlock($this->tenantA->id, 'footer_text', [], isActive: 0);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertNotFound();
    }

    public function test_guest_cannot_read_another_tenants_block(): void
    {
        $this->createContentBlock($this->tenantB->id, 'secret_block');

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/secret_block')
            ->assertNotFound();
    }

    public function test_guest_can_list_every_active_block_of_the_tenant(): void
    {
        $this->createContentBlock($this->tenantA->id, 'footer_text');
        $this->createContentBlock($this->tenantA->id, 'header_note');
        $this->createContentBlock($this->tenantA->id, 'hidden_note', [], isActive: 0);

        $keys = array_column(
            $this->guest($this->tenantA->id)
                ->getJson('/api/user/v1/cms/content-blocks')
                ->assertOk()
                ->json('data'),
            'key'
        );

        $this->assertEqualsCanonicalizing(['footer_text', 'header_note'], $keys);
    }

    // --- Cache invalidation ---
    //
    // Public key lookups are cached for 10 minutes, so every write must flush
    // the affected entry. These tests prime the cache through the real
    // endpoint, write, then re-read.

    public function test_update_invalidates_the_public_cache(): void
    {
        $block = $this->createContentBlock($this->tenantA->id, 'footer_text', [
            'en' => ['content' => 'Original'],
        ]);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertJsonPath('data.content', 'Original');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/content-blocks/{$block->id}", [
                'en' => ['content' => 'Revised'],
            ])
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertOk()
            ->assertJsonPath('data.content', 'Revised');
    }

    public function test_deactivating_a_block_invalidates_the_public_cache(): void
    {
        $block = $this->createContentBlock($this->tenantA->id, 'footer_text');

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertOk();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/cms/content-blocks/{$block->id}/toggle-is-active")
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertNotFound();
    }

    public function test_deleting_a_block_invalidates_the_public_cache(): void
    {
        $block = $this->createContentBlock($this->tenantA->id, 'footer_text');

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertOk();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/cms/content-blocks/{$block->id}")
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertNotFound();
    }

    public function test_renaming_a_key_invalidates_the_old_cached_entry(): void
    {
        $block = $this->createContentBlock($this->tenantA->id, 'footer_text');

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertOk();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/cms/content-blocks/{$block->id}", ['key' => 'footer_note'])
            ->assertOk();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_text')
            ->assertNotFound();

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/footer_note')
            ->assertOk();
    }

    // --- Auth and permissions ---

    public function test_tenant_endpoints_require_authentication(): void
    {
        $this->getJson('/api/tenant/v1/cms/content-blocks')->assertUnauthorized();
    }

    public function test_tenant_store_requires_the_create_permission(): void
    {
        $denied = $this->deniedTenantAdmin($this->tenantA);

        $this->actingAs($denied, 'tenant-api')
            ->postJson('/api/tenant/v1/cms/content-blocks', $this->validPayload())
            ->assertForbidden();
    }

    // --- Admin moderation (REQ-043-005) ---

    public function test_admin_sees_blocks_across_tenants(): void
    {
        $this->createContentBlock($this->tenantA->id, 'block_a');
        $this->createContentBlock($this->tenantB->id, 'block_b');

        $keys = array_column(
            $this->actingAs($this->platformAdmin, 'admin-api')
                ->getJson('/api/admin/v1/cms/content-blocks')
                ->assertOk()
                ->json('data.data'),
            'key'
        );

        $this->assertContains('block_a', $keys);
        $this->assertContains('block_b', $keys);
    }

    public function test_admin_moderation_deactivates_a_block(): void
    {
        $block = $this->createContentBlock($this->tenantA->id, 'illegal_block');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson("/api/admin/v1/cms/content-blocks/{$block->id}/moderate")
            ->assertOk();

        $this->assertEquals(0, $block->fresh()->is_active);

        $this->guest($this->tenantA->id)
            ->getJson('/api/user/v1/cms/content-blocks/illegal_block')
            ->assertNotFound();
    }

    public function test_admin_moderation_is_idempotent(): void
    {
        $block = $this->createContentBlock($this->tenantA->id, 'illegal_block', [], isActive: 0);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson("/api/admin/v1/cms/content-blocks/{$block->id}/moderate")
            ->assertOk();

        $this->assertEquals(0, $block->fresh()->is_active);
    }
}
