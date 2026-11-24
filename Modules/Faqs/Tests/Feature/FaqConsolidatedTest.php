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
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-039-005 (T016) — Consolidated coverage for reorder, User-surface
 * read-only scoping (active-only, own-tenant), and Vendor-surface scoping.
 *
 * Builds on T005 (tenant scoping) and T012 (vendor gating).
 */
class FaqConsolidatedTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $userA;

    private User $userB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'FCONS_A',
            'email' => 'fcons-a@example.test',
            'phone' => '+6000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'FCONS_B',
            'email' => 'fcons-b@example.test',
            'phone' => '+6000000002',
            'is_active' => 1,
        ]);

        $this->userA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'User A',
            'username' => 'fcons_user_a',
            'email' => 'fcons.user.a@example.test',
            'phone' => '+6100000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->userB = User::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'User B',
            'username' => 'fcons_user_b',
            'email' => 'fcons.user.b@example.test',
            'phone' => '+6100000002',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function createFaq(int $tenantId, string $question, string $answer, bool $isActive = true, int $sortOrder = 0): Faq
    {
        $category = FaqCategory::create([
            'tenant_id' => $tenantId,
            'is_active' => 1,
            'en' => ['name' => 'Help'],
            'ar' => ['name' => 'المساعدة'],
        ]);
        $faq = Faq::create([
            'tenant_id' => $tenantId,
            'faq_category_id' => $category->id,
            'is_active' => $isActive ? 1 : 0,
            'sort_order' => $sortOrder,
        ]);

        FaqTranslation::create([
            'faq_id' => $faq->id,
            'locale' => 'en',
            'question' => $question,
            'answer' => $answer,
        ]);

        return $faq;
    }

    // ─── Reorder: sort_order Rewrite ────────────────────────────────────

    public function test_reorder_rewrites_sort_order(): void
    {
        $faq1 = $this->createFaq($this->tenantA->id, 'Reorder Q1', 'Reorder A1', true, 0);
        $faq2 = $this->createFaq($this->tenantA->id, 'Reorder Q2', 'Reorder A2', true, 1);
        $faq3 = $this->createFaq($this->tenantA->id, 'Reorder Q3', 'Reorder A3', true, 2);

        // Use the Admin surface for reorder (no tenant permission issues)
        $admin = Admin::create([
            'name' => 'Reorder Admin',
            'username' => 'fcons_reorder_admin',
            'email' => 'fcons.reorder@example.test',
            'phone' => '6200000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $response = $this->actingAs($admin, 'admin-api')
            ->putJson('/api/admin/v1/faqs/reorder', [
                'ids' => [$faq3->id, $faq1->id, $faq2->id],
            ]);

        $response->assertOk();

        // Verify sort_order was rewritten in the new order. Positions are
        // 1-based — the same convention the `sort_order` rules enforce
        // (min:1) on every write.
        $this->assertEquals(1, $faq3->fresh()->sort_order);
        $this->assertEquals(2, $faq1->fresh()->sort_order);
        $this->assertEquals(3, $faq2->fresh()->sort_order);
    }

    // ─── User Surface: Active-Only, Own-Tenant ─────────────────────────

    public function test_user_index_returns_active_faqs_for_own_tenant(): void
    {
        $activeFaq = $this->createFaq($this->tenantA->id, 'Active Q', 'Active A', true);
        $inactiveFaq = $this->createFaq($this->tenantA->id, 'Inactive Q', 'Inactive A', false);
        $otherTenantFaq = $this->createFaq($this->tenantB->id, 'Other Q', 'Other A', true);

        $response = $this->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/faqs');

        $response->assertOk();

        $returnedIds = collect($response->json('data.data'))->pluck('id')->all();

        $this->assertContains($activeFaq->id, $returnedIds);
        $this->assertNotContains($inactiveFaq->id, $returnedIds);
        $this->assertNotContains($otherTenantFaq->id, $returnedIds);
    }

    public function test_user_show_returns_active_faq_from_own_tenant(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Show Q', 'Show A', true);

        $response = $this->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/faqs/'.$faq->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $faq->id);
    }

    public function test_inactive_category_hides_its_active_faq_from_guest_list_and_detail(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Hidden answer', 'Answer');
        FaqCategory::withoutActiveScope()->whereKey($faq->faq_category_id)->update(['is_active' => 0]);
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id);

        $this->getJson('/api/user/v1/faqs')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson('/api/user/v1/faqs/'.$faq->id)->assertNotFound();
    }

    public function test_guest_can_search_in_arabic_and_change_one_helpfulness_vote(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Delivery', 'Answer');
        $faq->translateOrNew('ar')->fill(['question' => 'الشحن', 'answer' => 'الإجابة']);
        $faq->save();
        config(['tenancy.enabled' => false]);
        $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => null]);
        $this->withHeaders([
            'X-Tenant-ID' => (string) $this->tenantA->id,
            'X-Session-Id' => 'faq-session-one',
        ]);

        $this->getJson('/api/user/v1/faqs?'.http_build_query(['locale' => 'ar', 'search' => 'الشحن']))
            ->assertOk()->assertHeader('Content-Language', 'ar')
            ->assertJsonPath('data.data.0.question', 'الشحن');

        $url = '/api/user/v1/faqs/'.$faq->id;
        $this->putJson($url.'/helpfulness', ['helpful' => 1])->assertOk()->assertJsonPath('data.helpful_count', 1);
        $this->putJson($url.'/helpfulness', ['helpful' => 1])->assertOk()->assertJsonPath('data.helpful_count', 1);
        $this->putJson($url.'/helpfulness', ['helpful' => 0])->assertOk()->assertJsonPath('data.not_helpful_count', 1);
        $this->getJson($url)->assertOk()->assertJsonPath('data.viewer_vote', 0)->assertJsonPath('data.helpful_count', 0);
    }

    public function test_user_category_filter_paginates_only_matching_faqs(): void
    {
        $category = FaqCategory::create(['tenant_id' => $this->tenantA->id, 'is_active' => 1, 'sort_order' => 0]);
        $first = $this->createFaq($this->tenantA->id, 'First matching question', 'Answer', sortOrder: 1);
        $second = $this->createFaq($this->tenantA->id, 'Second matching question', 'Answer', sortOrder: 2);
        foreach ([$first, $second] as $faq) {
            $faq->update(['faq_category_id' => $category->id]);
        }
        $this->createFaq($this->tenantA->id, 'Other question', 'Answer');

        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/faqs?category_id='.$category->id.'&per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $second->id)
            ->assertJsonPath('data.pagination.mode', 'offset')
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.current_page', 2);
    }

    public function test_user_show_returns_404_for_inactive_faq(): void
    {
        $faq = $this->createFaq($this->tenantA->id, 'Inactive Show Q', 'Inactive Show A', false);

        $this->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/faqs/'.$faq->id)
            ->assertNotFound();
    }

    public function test_user_show_returns_404_for_other_tenant_faq(): void
    {
        $faq = $this->createFaq($this->tenantB->id, 'Other Tenant Q', 'Other Tenant A', true);

        $this->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/faqs/'.$faq->id)
            ->assertNotFound();
    }

    public function test_user_show_returns_404_for_missing_faq(): void
    {
        $this->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/faqs/999999')
            ->assertNotFound();
    }

    // ─── User Surface: FAQ Categories ────────────────────────────────────

    public function test_user_index_returns_categories_for_own_tenant(): void
    {
        $catA = FaqCategory::create([
            'tenant_id' => $this->tenantA->id,
            'is_active' => 1,
            'sort_order' => 0,
        ]);
        FaqCategoryTranslation::create([
            'faq_category_id' => $catA->id,
            'locale' => 'en',
            'name' => 'User Cat A',
            'slug' => 'user-cat-a-'.$catA->id,
        ]);

        $catB = FaqCategory::create([
            'tenant_id' => $this->tenantB->id,
            'is_active' => 1,
            'sort_order' => 0,
        ]);
        FaqCategoryTranslation::create([
            'faq_category_id' => $catB->id,
            'locale' => 'en',
            'name' => 'User Cat B',
            'slug' => 'user-cat-b-'.$catB->id,
        ]);

        $response = $this->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/faq-categories');

        $response->assertOk();

        $returnedIds = collect($response->json('data.data'))->pluck('id')->all();

        $this->assertContains($catA->id, $returnedIds);
        $this->assertNotContains($catB->id, $returnedIds);
    }

    // ─── Vendor Surface: Cross-Workspace FAQ Category Invisible ──────────

    public function test_vendor_index_returns_categories_for_approved_workspace(): void
    {
        $vendor = Vendor::create([
            'slug' => 'fcons-vendor',
            'email' => 'fcons-vendor@example.test',
            'phone' => '+6300000001',
            'is_active' => 1,
        ]);

        $vendorAdmin = VendorAdmin::create([
            'vendor_id' => $vendor->id,
            'role_id' => VendorRole::create([
                'vendor_id' => $vendor->id,
                'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Consolidated Vendor Admin',
            'email' => 'fcons-vendor@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        TenantVendor::create([
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        $catA = FaqCategory::create([
            'tenant_id' => $this->tenantA->id,
            'is_active' => 1,
            'sort_order' => 0,
        ]);
        FaqCategoryTranslation::create([
            'faq_category_id' => $catA->id,
            'locale' => 'en',
            'name' => 'Vendor Cat A',
            'slug' => 'vendor-cat-a-'.$catA->id,
        ]);

        $response = $this->actingAs($vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faq-categories?search=vendor-cat-a');

        $response->assertOk();
        $response->assertJsonPath('data.data.0.id', $catA->id);

        $first = $this->createFaq($this->tenantA->id, 'Vendor delivery first', 'Answer', sortOrder: 1);
        $second = $this->createFaq($this->tenantA->id, 'Vendor delivery second', 'Answer', sortOrder: 2);
        $this->createFaq($this->tenantA->id, 'Vendor delivery uncategorized', 'Answer');
        $nonMatching = $this->createFaq($this->tenantA->id, 'Other question', 'Answer');
        foreach ([$first, $second, $nonMatching] as $faq) {
            $faq->update(['faq_category_id' => $catA->id]);
        }
        $this->createFaq($this->tenantB->id, 'Vendor delivery other tenant', 'Answer');

        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/faqs?search=delivery&per_page=1&page=2&faqCategoryId='.$catA->id)
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $second->id)
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.current_page', 2);
    }
}
