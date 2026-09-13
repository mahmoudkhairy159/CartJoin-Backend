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
 * REQ-039-005 — Admin and Tenant CRUD coverage, auth gates, and validation.
 *
 * Tests the basic CRUD lifecycle across Admin and Tenant surfaces, plus
 * authentication and validation edge cases. Does NOT duplicate the
 * tenant-scoping or vendor-gating tests (those have their own files).
 */
class FaqControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Admin $platformAdmin;

    private TenantAdmin $tenantAdminA;

    private FaqCategory $categoryA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'FCTRL_A',
            'email' => 'fctrl-a@example.test',
            'phone' => '+8000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'FCTRL_B',
            'email' => 'fctrl-b@example.test',
            'phone' => '+8000000002',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'fctrl_platform_admin',
            'email' => 'fctrl.platform@example.test',
            'phone' => '8100000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->tenantAdminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantA->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant A Admin',
            'username' => 'fctrl_tenant_a',
            'email' => 'fctrl.tenant.a@example.test',
            'phone' => '+8200000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->categoryA = $this->createCategory($this->tenantA->id, 'Category A');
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

    private function faqPayload(array $overrides = []): array
    {
        return array_merge([
            'en' => ['question' => 'Test Question', 'answer' => 'Test Answer'],
            'ar' => ['question' => 'سؤال اختبار', 'answer' => 'إجابة اختبار'],
            'is_active' => 1,
        ], $overrides);
    }

    // ─── Admin CRUD ──────────────────────────────────────────────────────

    public function test_admin_store_creates_faq(): void
    {
        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/faqs', array_merge($this->faqPayload(), [
                'tenant_id' => $this->tenantA->id,
            ]));

        // handleStore() answers 201 with a message only — no data envelope.
        $response->assertCreated();
        $this->assertDatabaseHas('faqs', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_admin_store_with_category(): void
    {
        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/faqs', array_merge($this->faqPayload(), [
                'tenant_id' => $this->tenantA->id,
                'faq_category_id' => $this->categoryA->id,
            ]));

        $response->assertCreated();
        $this->assertDatabaseHas('faqs', [
            'tenant_id' => $this->tenantA->id,
            'faq_category_id' => $this->categoryA->id,
        ]);
    }

    public function test_admin_show_returns_faq(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Show Q', 'Show A');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/faqs/'.$faq->id)
            ->assertOk()
            ->assertJsonPath('data.id', $faq->id);
    }

    public function test_admin_update_updates_faq(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Old Q', 'Old A');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson('/api/admin/v1/faqs/'.$faq->id, [
                'en' => ['question' => 'Updated Q', 'answer' => 'Updated A'],
                'ar' => ['question' => 'سؤال محدث', 'answer' => 'إجابة محدثة'],
                'is_active' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('message', __('faqs::app.faqs.updated-successfully'));
    }

    public function test_admin_destroy_deletes_faq(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Delete Q', 'Delete A');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->deleteJson('/api/admin/v1/faqs/'.$faq->id)
            ->assertOk();

        $this->assertDatabaseMissing('faqs', ['id' => $faq->id]);
    }

    public function test_admin_index_lists_faqs(): void
    {
        $this->createFaq($this->tenantA->id, 'Index Q1', 'Index A1');
        $this->createFaq($this->tenantA->id, 'Index Q2', 'Index A2');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/faqs')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_admin_toggle_is_active_flips_status(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Toggle Q', 'Toggle A');
        $this->assertEquals(1, $faq->fresh()->is_active);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->patchJson('/api/admin/v1/faqs/'.$faq->id.'/toggle-is-active')
            ->assertOk();

        $this->assertEquals(0, $faq->fresh()->is_active);
    }

    // ─── Auth ──────────────────────────────────────────────────────────────

    public function test_admin_store_requires_authentication(): void
    {
        $this->postJson('/api/admin/v1/faqs', array_merge($this->faqPayload(), [
            'tenant_id' => $this->tenantA->id,
        ]))->assertUnauthorized();
    }

    public function test_tenant_store_requires_authentication(): void
    {
        $this->postJson('/api/tenant/v1/faqs', $this->faqPayload())
            ->assertUnauthorized();
    }

    // ─── Validation ────────────────────────────────────────────────────────

    public function test_admin_store_validates_required_fields(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/faqs', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tenant_id', 'en.question', 'en.answer', 'ar.question', 'ar.answer', 'is_active']);
    }

    public function test_admin_store_validates_tenant_exists(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/faqs', array_merge($this->faqPayload(), [
                'tenant_id' => 999999,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tenant_id']);
    }

    // ─── Tenant CRUD ──────────────────────────────────────────────────────

    public function test_tenant_store_creates_faq_for_own_tenant(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/faqs', $this->faqPayload());

        $response->assertCreated();
        $this->assertDatabaseHas('faqs', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_tenant_store_ignores_body_tenant_id(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/faqs', array_merge($this->faqPayload(), [
                'tenant_id' => $this->tenantB->id,
            ]))
            ->assertCreated();

        $this->assertDatabaseMissing('faqs', ['tenant_id' => $this->tenantB->id]);
        $this->assertDatabaseHas('faqs', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_tenant_toggle_is_active(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Tenant Toggle Q', 'Tenant Toggle A');
        $this->assertEquals(1, $faq->fresh()->is_active);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson('/api/tenant/v1/faqs/'.$faq->id.'/toggle-is-active')
            ->assertOk();

        $this->assertEquals(0, $faq->fresh()->is_active);
    }

    // ─── 404 on Missing Record ───────────────────────────────────────────

    public function test_admin_show_returns_404_for_missing_faq(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/faqs/999999')
            ->assertNotFound();
    }
}
