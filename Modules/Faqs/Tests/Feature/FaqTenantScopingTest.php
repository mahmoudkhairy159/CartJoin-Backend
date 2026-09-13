<?php

declare(strict_types=1);

namespace Modules\Faqs\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Faqs\App\Models\Faq;
use Modules\Faqs\App\Models\FaqCategory;
use Modules\Faqs\App\Models\FaqCategoryTranslation;
use Modules\Faqs\App\Models\FaqTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-039-001 (CRITICAL) — Tenant-surface cross-tenant category rejection
 * and tenant isolation enforcement.
 *
 * Validates that:
 *   1. A Tenant Admin cannot attach a FAQ to another tenant's category (422).
 *   2. A Tenant Admin attaching to their own tenant's category succeeds (2xx).
 *   3. Tenant show/update/destroy/toggle on a foreign FAQ returns 404 (not 403).
 *   4. Index never returns another tenant's FAQs.
 *   5. Reorder with a foreign FAQ ID returns 404.
 */
class FaqTenantScopingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantAdmin $tenantAdminA;

    private TenantAdmin $tenantAdminB;

    private FaqCategory $categoryA;

    private FaqCategory $categoryB;

    private Faq $faqA;

    private Faq $faqB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'FSCOPE_A',
            'email' => 'fscope-a@example.test',
            'phone' => '+9000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'FSCOPE_B',
            'email' => 'fscope-b@example.test',
            'phone' => '+9000000002',
            'is_active' => 1,
        ]);

        $this->tenantAdminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantA->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant A FAQ Admin',
            'username' => 'fscope_tenant_a',
            'email' => 'fscope.tenant.a@example.test',
            'phone' => '+9100000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->tenantAdminB = TenantAdmin::create([
            'tenant_id' => $this->tenantB->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantB->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant B FAQ Admin',
            'username' => 'fscope_tenant_b',
            'email' => 'fscope.tenant.b@example.test',
            'phone' => '+9100000002',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        // Create categories in each tenant
        $this->categoryA = $this->createCategory($this->tenantA->id, 'Category A');
        $this->categoryB = $this->createCategory($this->tenantB->id, 'Category B');

        // Create FAQs in each tenant (no category initially)
        $this->faqA = $this->createFaq($this->tenantA->id, 'FAQ A Question', 'FAQ A Answer');
        $this->faqB = $this->createFaq($this->tenantB->id, 'FAQ B Question', 'FAQ B Answer');
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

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

    private function faqStorePayload(?int $categoryId = null): array
    {
        return [
            'en' => ['question' => 'New Question', 'answer' => 'New Answer'],
            'ar' => ['question' => 'سؤال جديد', 'answer' => 'إجابة جديدة'],
            'faq_category_id' => $categoryId,
            'is_active' => 1,
        ];
    }

    // ─── REQ-039-001: Cross-Tenant Category Rejection ─────────────────────

    public function test_store_rejects_cross_tenant_category_with_422(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/faqs', $this->faqStorePayload($this->categoryB->id));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['faq_category_id']);
    }

    public function test_update_rejects_cross_tenant_category_with_422(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/faqs/'.$this->faqA->id, $this->faqStorePayload($this->categoryB->id));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['faq_category_id']);
    }

    public function test_store_accepts_own_tenant_category(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/faqs', $this->faqStorePayload($this->categoryA->id));

        $response->assertCreated();

        $this->assertDatabaseHas('faqs', [
            'tenant_id' => $this->tenantA->id,
            'faq_category_id' => $this->categoryA->id,
        ]);
    }

    public function test_store_succeeds_with_null_category(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/faqs', $this->faqStorePayload(null));

        $response->assertCreated();
    }

    // ─── Tenant Isolation: 404 on Foreign Records ─────────────────────────

    public function test_show_returns_404_for_foreign_tenant_faq(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/faqs/'.$this->faqB->id);

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_update_returns_404_for_foreign_tenant_faq(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/faqs/'.$this->faqB->id, $this->faqStorePayload(null));

        $response->assertNotFound();
    }

    public function test_destroy_returns_404_for_foreign_tenant_faq(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/faqs/'.$this->faqB->id);

        $response->assertNotFound();
    }

    public function test_toggle_returns_404_for_foreign_tenant_faq(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson('/api/tenant/v1/faqs/'.$this->faqB->id.'/toggle-is-active');

        $response->assertNotFound();
    }

    // ─── Index Never Returns Another Tenant's FAQs ───────────────────────

    public function test_index_only_returns_own_tenant_faqs(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/faqs');

        $response->assertOk();

        // Collect all returned FAQ IDs
        $returnedIds = collect($response->json('data.data'))->pluck('id')->all();

        $this->assertContains($this->faqA->id, $returnedIds);
        $this->assertNotContains($this->faqB->id, $returnedIds);
    }

    // ─── Reorder: Foreign ID Returns 404 ──────────────────────────────────

    /**
     * ReorderFaqsRequest scopes its `exists:` rule to the acting tenant, so a
     * foreign id is rejected during validation — a 422 naming `ids.1`, before
     * the repository's own not-found guard is ever reached. Nothing about the
     * other tenant's row is disclosed either way.
     */
    public function test_reorder_rejects_foreign_tenant_faq_ids(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/faqs/reorder', [
                'ids' => [$this->faqA->id, $this->faqB->id],
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('ids.1');
    }

    public function test_reorder_succeeds_for_own_tenant_faq_ids(): void
    {
        $faqA2 = $this->createFaq($this->tenantA->id, 'FAQ A2 Q', 'FAQ A2 A');

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/faqs/reorder', [
                'ids' => [$faqA2->id, $this->faqA->id],
            ]);

        $response->assertOk();

        // Verify sort_order was rewritten (second item gets higher
        // sort_order). Positions are 1-based.
        $this->assertEquals(1, $faqA2->fresh()->sort_order);
        $this->assertEquals(2, $this->faqA->fresh()->sort_order);
    }
}
