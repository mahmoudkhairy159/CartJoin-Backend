<?php

declare(strict_types=1);

namespace Modules\Faqs\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Faqs\App\Models\Faq;
use Modules\Faqs\App\Models\FaqCategory;
use Modules\Faqs\App\Models\FaqCategoryTranslation;
use Modules\Faqs\App\Models\FaqTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * Post-audit business logic tests for the Faqs module.
 *
 * Covers:
 *   1. updateOne tenant_id immutability — tenant-surface update cannot change
 *      tenant_id even if client-supplied in the payload.
 *   2. Collection resource fields — list endpoints return surface-appropriate
 *      fields (translations on admin/tenant, minimal on user).
 *   3. Scoped toggleIsActive — tenant surface toggle scoped by tenant_id.
 */
class FaqBusinessFixesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantAdmin $tenantAdminA;

    private Admin $admin;

    private Faq $faqA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'BFINX_A',
            'email' => 'bfix-a@example.test',
            'phone' => '+7000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'BFINX_B',
            'email' => 'bfix-b@example.test',
            'phone' => '+7000000002',
            'is_active' => 1,
        ]);

        $this->tenantAdminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantA->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant A Admin',
            'username' => 'bfix_tenant_a',
            'email' => 'bfix.tenant.a@example.test',
            'phone' => '+7100000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->admin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'bfix_admin',
            'email' => 'bfix.admin@example.test',
            'phone' => '7200000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->faqA = $this->createFaq($this->tenantA->id, 'FAQ A Q', 'FAQ A A');
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function createFaq(int $tenantId, string $question, string $answer, ?int $categoryId = null): Faq
    {
        $faq = Faq::create([
            'tenant_id' => $tenantId,
            'faq_category_id' => $categoryId,
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        FaqTranslation::create([
            'faq_id' => $faq->id,
            'locale' => 'en',
            'question' => $question,
            'answer' => $answer,
        ]);

        return $faq;
    }

    private function createCategory(int $tenantId, string $name): FaqCategory
    {
        $category = FaqCategory::create([
            'tenant_id' => $tenantId,
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        FaqCategoryTranslation::create([
            'faq_category_id' => $category->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => \Str::slug($name).'-'.$category->id,
        ]);

        return $category;
    }

    private function faqUpdatePayload(): array
    {
        return [
            'en' => ['question' => 'Updated Q', 'answer' => 'Updated A'],
            'ar' => ['question' => 'سؤال محدث', 'answer' => 'إجابة محدثة'],
            'is_active' => 1,
        ];
    }

    // ─── Gap 5: updateOne tenant_id immutability ──────────────────────────

    public function test_tenant_update_cannot_inject_foreign_tenant_id(): void
    {
        // Tenant A admin attempts to update FAQ with tenant_id = Tenant B.
        // The service's updateOne() should strip tenant_id, leaving it unchanged.
        $payload = array_merge($this->faqUpdatePayload(), [
            'tenant_id' => $this->tenantB->id,
        ]);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/faqs/'.$this->faqA->id, $payload);

        $response->assertOk();

        // tenant_id must remain unchanged (still tenant A)
        $this->assertEquals(
            $this->tenantA->id,
            $this->faqA->fresh()->tenant_id,
            'tenant_id must be immutable on tenant-surface update'
        );
    }

    public function test_admin_update_can_set_tenant_id(): void
    {
        // Admin is global and trusted — tenant_id can be set by admin.
        $faqB = $this->createFaq($this->tenantA->id, 'Admin Move Q', 'Admin Move A');

        $payload = array_merge($this->faqUpdatePayload(), [
            'tenant_id' => $this->tenantB->id,
        ]);

        $response = $this->actingAs($this->admin, 'admin-api')
            ->putJson('/api/admin/v1/faqs/'.$faqB->id, $payload);

        $response->assertOk();

        // Admin is allowed to change tenant_id
        $this->assertEquals(
            $this->tenantB->id,
            $faqB->fresh()->tenant_id,
            'Admin surface should be able to change tenant_id'
        );
    }

    public function test_admin_update_does_not_leave_a_faq_linked_to_its_old_tenant_category(): void
    {
        $category = $this->createCategory($this->tenantA->id, 'Original category');
        $faq = $this->createFaq($this->tenantA->id, 'Move Q', 'Move A', $category->id);
        $this->actingAs($this->admin, 'admin-api')->putJson('/api/admin/v1/faqs/'.$faq->id, [
            ...$this->faqUpdatePayload(),
            'tenant_id' => $this->tenantB->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['faq_category_id']);

        $this->assertDatabaseHas('faqs', ['id' => $faq->id, 'tenant_id' => $this->tenantA->id, 'faq_category_id' => $category->id]);
    }

    public function test_faq_publication_requires_both_translations_and_is_idempotent(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Publish Q', 'Publish A');
        $faq->update(['is_active' => 0]);
        $url = '/api/admin/v1/faqs/'.$faq->id;
        $this->actingAs($this->admin, 'admin-api');

        $this->getJson($url.'/preview')->assertOk()->assertJsonPath('data.translation_status.ar', false);
        $this->patchJson($url.'/publication', ['is_active' => 1])->assertUnprocessable()->assertJsonValidationErrors(['ar']);
        $this->putJson($url, [...$this->faqUpdatePayload(), 'is_active' => 0, 'sort_order' => null])->assertOk();
        $this->patchJson($url.'/publication', ['is_active' => 1])->assertOk()->assertJsonPath('data.is_active', 1);
        $this->patchJson($url.'/publication', ['is_active' => 1])->assertOk()->assertJsonPath('data.is_active', 1);

        $categoryId = $faq->fresh()->faq_category_id;
        $this->assertDatabaseHas('faq_categories', ['id' => $categoryId, 'tenant_id' => $this->tenantA->id, 'is_general' => 1]);
    }

    public function test_category_cannot_be_deleted_while_any_faq_is_linked(): void
    {
        $category = $this->createCategory($this->tenantA->id, 'Still in use');
        $faq = $this->createFaq($this->tenantA->id, 'Draft Q', 'Draft A', $category->id);
        $faq->update(['is_active' => 0]);

        $this->actingAs($this->admin, 'admin-api')
            ->deleteJson('/api/admin/v1/faq-categories/'.$category->id)->assertConflict();

        $this->assertDatabaseHas('faqs', ['id' => $faq->id, 'faq_category_id' => $category->id]);
    }

    // ─── Gap 1+4: Collection resource fields ─────────────────────────────

    /**
     * The list uses ShortFaqResource, which carries `question`/`answer` in the
     * active locale and leaves the full translation map to the detail
     * resource — a list does not need every locale of every row.
     */
    public function test_admin_collection_carries_the_active_locale_text(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/faqs');

        $response->assertOk();

        $faqData = $response->json('data.data.0');

        $this->assertArrayHasKey('question', $faqData);
        $this->assertArrayHasKey('answer', $faqData);
        $this->assertArrayNotHasKey('translations', $faqData);
    }

    public function test_tenant_collection_carries_the_active_locale_text(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/faqs');

        $response->assertOk();

        $faqData = $response->json('data.data.0');

        $this->assertArrayHasKey('question', $faqData);
        $this->assertArrayHasKey('answer', $faqData);
        $this->assertArrayNotHasKey('translations', $faqData);
    }

    public function test_admin_collection_includes_tenant_id(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/faqs');

        $response->assertOk();

        $faqData = $response->json('data.data.0');

        $this->assertArrayHasKey('tenant_id', $faqData,
            'Admin FaqResource must include tenant_id');
    }

    public function test_tenant_collection_excludes_tenant_id(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/faqs');

        $response->assertOk();

        $faqData = $response->json('data.data.0');

        // Tenant surface does not expose tenant_id
        $this->assertArrayNotHasKey('tenant_id', $faqData,
            'Tenant FaqResource must not include tenant_id');
    }

    // ─── Gap 2: Scoped toggleIsActive ────────────────────────────────────

    public function test_tenant_toggle_is_active_scoped_to_own_tenant(): void
    {
        // FAQ A starts active
        $this->assertEquals(1, $this->faqA->is_active);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson('/api/tenant/v1/faqs/'.$this->faqA->id.'/toggle-is-active');

        $response->assertOk();

        $this->assertEquals(0, $this->faqA->fresh()->is_active);
    }

    public function test_tenant_toggle_returns_404_for_foreign_faq(): void
    {
        $faqB = $this->createFaq($this->tenantB->id, 'Foreign Toggle Q', 'Foreign Toggle A');

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson('/api/tenant/v1/faqs/'.$faqB->id.'/toggle-is-active');

        $response->assertNotFound();
    }
}
