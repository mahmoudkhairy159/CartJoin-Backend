<?php

declare(strict_types=1);

namespace Modules\FlashSale\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleReminderInterface;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\FlashSale\App\Enums\FlashSaleAllocationStatus;
use Modules\FlashSale\App\Enums\FlashSaleProposalStatus;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\DTOs\PaidOrderBasisData;
use Modules\Order\App\DTOs\PaidOrderItemBasisData;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

final class FlashSaleMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_offer_is_dual_scoped_and_approval_requires_the_current_revision(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $outside = Tenant::factory()->create(['is_active' => 1]);
        [$seller, $variant] = $this->seller($tenant);
        [$otherSeller, $otherVariant] = $this->seller($tenant);
        $sale = $this->campaign($tenant);
        $campaignPath = '/api/vendor/v1/flash-sales/'.$sale->id.'/proposals';
        $terms = ['variant_id' => $variant->id, 'sale_price' => '80.00', 'max_markdown_per_unit' => '20.00',
            'stock_limit' => 20, 'per_buyer_limit' => 2, 'allow_stacking' => false];

        $this->postJson($campaignPath, $terms)->assertUnauthorized();
        $this->actingAs($seller, 'vendor-api')->postJson($campaignPath, $terms, ['X-Tenant-ID' => (string) $outside->id])->assertNotFound();
        $headers = ['X-Tenant-ID' => (string) $tenant->id];
        $this->postJson($campaignPath, $terms + ['tenant_id' => $outside->id, 'vendor_id' => $otherSeller->vendor_id], $headers)
            ->assertCreated()->assertJsonPath('data.vendor_id', $seller->vendor_id)->assertJsonPath('data.max_discount_exposure', '400.00');
        $retry = $this->postJson($campaignPath, $terms, $headers)->assertOk();
        $id = $retry->json('data.id');
        $this->postJson($campaignPath, [...$terms, 'variant_id' => $otherVariant->id], $headers)->assertNotFound();
        $this->actingAs($otherSeller, 'vendor-api')->getJson($campaignPath, $headers)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($campaignPath.'?page=0&per_page[]=2', $headers)
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($campaignPath.'?perPage=90', $headers)->assertOk()->assertJsonPath('data.pagination.per_page', 50);
        $this->getJson('/api/vendor/v1/flash-sales/'.$this->campaign($outside)->id.'/proposals?page[]=1', $headers)
            ->assertNotFound();
        $this->deleteJson($campaignPath.'/'.$id, [], $headers)->assertNotFound();

        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $reviewer = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $decisionPath = '/api/tenant/v1/flash-sales/'.$sale->id.'/proposals/'.$id.'/approve';
        $this->actingAs($reviewer, 'tenant-api')->postJson($decisionPath, ['revision' => 2])->assertUnprocessable();
        $this->getJson('/api/tenant/v1/flash-sales/'.$sale->id.'/proposals?per_page[]=2')
            ->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $approved = $this->postJson($decisionPath, ['revision' => 1])->assertOk()->assertJsonPath('data.status', FlashSaleProposalStatus::APPROVED->value);
        $approvedEnrollmentId = $approved->json('data.approved_enrollment_id');
        $this->postJson($decisionPath, ['revision' => 1])->assertOk()->assertJsonPath('data.approved_enrollment_id', $approvedEnrollmentId);
        $this->assertDatabaseHas('flash_sale_products', [
            'id' => $approvedEnrollmentId, 'tenant_id' => $tenant->id, 'variant_id' => $variant->id, 'vendor_proposal_id' => $id,
        ]);

        DB::table('flash_sale_products')->where('tenant_id', $tenant->id)->where('id', $approvedEnrollmentId)->update(['sold_count' => 3]);
        $revised = $this->actingAs($seller, 'vendor-api')->postJson($campaignPath, [
            ...$terms, 'sale_price' => '85.00', 'replaces_proposal_id' => $id,
        ], $headers)->assertCreated()->assertJsonPath('data.revision', 2)->json('data.id');
        $revisedPath = '/api/tenant/v1/flash-sales/'.$sale->id.'/proposals/'.$revised.'/approve';
        $this->actingAs($reviewer, 'tenant-api')->postJson($revisedPath, ['revision' => 1])->assertUnprocessable();
        $this->postJson($revisedPath, ['revision' => 2])->assertOk()->assertJsonPath('data.approved_enrollment_id', $approvedEnrollmentId);
        $this->assertDatabaseHas('flash_sale_products', ['id' => $approvedEnrollmentId, 'sold_count' => 3, 'vendor_proposal_id' => $revised]);
        $this->actingAs($seller, 'vendor-api')->deleteJson($campaignPath.'/'.$revised, [], $headers)->assertOk()
            ->assertJsonPath('data.status', FlashSaleProposalStatus::WITHDRAWN->value);
        $this->assertDatabaseHas('flash_sale_products', ['id' => $approvedEnrollmentId, 'sold_count' => 3, 'is_active' => 0]);
    }

    public function test_rejected_enrollment_deletion_does_not_report_draft_removal(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $sale = $this->campaign($tenant);
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $offer = FlashSaleProduct::create(['tenant_id' => $tenant->id, 'flash_sale_id' => $sale->id,
            'variant_id' => 123, 'sale_price' => '80.00', 'stock_limit' => 10, 'sold_count' => 0, 'is_active' => 1]);
        $path = '/api/tenant/v1/flash-sales/'.$sale->id.'/products/'.$offer->variant_id;
        $this->actingAs($staff, 'tenant-api');

        $dispatcher = FlashSaleProduct::getEventDispatcher();
        FlashSaleProduct::setEventDispatcher(clone $dispatcher);
        FlashSaleProduct::deleting(static fn () => false);
        try {
            $this->deleteJson($path)->assertServerError();
        } finally {
            FlashSaleProduct::setEventDispatcher($dispatcher);
        }

        $this->assertModelExists($offer);
        $this->deleteJson($path)->assertOk();
        $this->assertModelMissing($offer);
    }

    public function test_rejected_enrollment_archive_keeps_the_vendor_proposal_approved(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        [$seller, $variant] = $this->seller($tenant);
        $sale = $this->campaign($tenant);
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $reviewer = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $marketplace = app(FlashSaleMarketplaceInterface::class);
        $proposal = $marketplace->submit($tenant->id, $sale->id, $seller->vendor_id, $seller->id, [
            'variant_id' => $variant->id, 'sale_price' => '80.00', 'max_markdown_per_unit' => '20.00',
            'stock_limit' => 20, 'per_buyer_limit' => 2, 'allow_stacking' => false,
        ]);
        $approved = $marketplace->decide($tenant->id, $sale->id, $proposal->id, $reviewer->id, 1, true, null);
        $dispatcher = FlashSaleProduct::getEventDispatcher();
        FlashSaleProduct::setEventDispatcher(clone $dispatcher);
        FlashSaleProduct::updating(static fn () => false);
        try {
            $response = $this->actingAs($seller, 'vendor-api')->deleteJson('/api/vendor/v1/flash-sales/'.$sale->id.'/proposals/'.$proposal->id, [], [
                'X-Tenant-ID' => (string) $tenant->id,
            ]);
        } finally {
            FlashSaleProduct::setEventDispatcher($dispatcher);
        }

        $this->assertSame(FlashSaleProposalStatus::APPROVED, $approved->fresh()->status);
        $this->assertDatabaseHas('flash_sale_products', ['id' => $approved->approved_enrollment_id, 'is_active' => 1, 'archived_at' => null]);
        $response->assertServerError();
    }

    public function test_opted_in_buyer_gets_one_launch_reminder_in_its_tenant(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $other = Tenant::factory()->create(['is_active' => 1]);
        $buyer = User::factory()->create(['is_active' => 1, 'is_guest' => 0, 'blocked' => 0, 'preferable_language' => 'ar']);
        DB::table('tenant_customers')->insert(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $sale = $this->campaign($tenant, published: true);
        $sale->translateOrNew('ar')->name = 'عرض نوفمبر';
        $sale->translateOrNew('ar')->slug = 'november-offer-ar';
        $sale->save();
        $otherSale = $this->campaign($other, published: true);
        $headers = ['X-Tenant-ID' => (string) $tenant->id];
        $path = '/api/user/v1/flash-sales/'.$sale->id.'/reminder';
        $this->putJson($path, [], $headers)->assertUnauthorized();
        $this->actingAs($buyer, 'user-api')->putJson($path, [], $headers)->assertOk()->assertJsonPath('data.subscribed', true);
        $this->putJson($path, [], $headers)->assertOk();
        $this->deleteJson('/api/user/v1/flash-sales/'.$otherSale->id.'/reminder', [], $headers)->assertNotFound();
        $this->assertDatabaseHas('flash_sale_reminders', ['tenant_id' => $tenant->id, 'flash_sale_id' => $sale->id, 'user_id' => $buyer->id, 'sent_at' => null]);

        $this->mock(FlashSaleStorefrontInterface::class)->shouldReceive('hasSellableProducts')->atLeast()->once()->andReturn(true);
        $this->travel(2)->minutes();
        $this->assertSame('active', $sale->fresh()->phase());
        $service = app(FlashSaleReminderInterface::class);
        $service->deliver($tenant->id);
        $service->deliver($tenant->id);

        $notices = DB::table('system_notifications')->where('user_id', $buyer->id)->where('tenant_id', $tenant->id)->pluck('id');
        $this->assertCount(1, $notices);
        $arabicTitle = __('flashsale::marketplace.notices.live.title', [], 'ar');
        $this->assertNotSame(__('flashsale::marketplace.notices.live.title', [], 'en'), $arabicTitle);
        $this->assertDatabaseHas('system_notification_translations', ['system_notification_id' => $notices->first(), 'locale' => 'ar', 'title' => $arabicTitle]);
    }

    public function test_campaign_report_uses_captured_facts_and_flags_legacy_units(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $sale = $this->campaign($tenant);
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $offer = FlashSaleProduct::create(['tenant_id' => $tenant->id, 'flash_sale_id' => $sale->id,
            'variant_id' => 123, 'sale_price' => '80.00', 'stock_limit' => 10, 'sold_count' => 3, 'is_active' => 1]);
        DB::table('flash_sale_allocations')->insert([
            'tenant_id' => $tenant->id, 'flash_sale_product_id' => $offer->id, 'order_id' => 42,
            'order_item_id' => 7, 'currency_id' => 3, 'user_id' => 100, 'quantity' => 2,
            'discount_amount' => '40.00', 'status' => FlashSaleAllocationStatus::CAPTURED->value,
        ]);
        $this->mock(PaidOrderItemBasisInterface::class)->shouldReceive('forOrder')->once()->with($tenant->id, 42)
            ->andReturn(new PaidOrderBasisData(3, [new PaidOrderItemBasisData(7, 2, '160.00', '0.00', '0.00', '160.00', '0.00', '40.00')], '0.00', '0.00'));

        $this->actingAs($staff, 'tenant-api')->getJson('/api/tenant/v1/flash-sales/'.$sale->id.'/report')->assertOk()
            ->assertJsonPath('data.items.0.paid_units', 2)->assertJsonPath('data.items.0.available_units', 7)
            ->assertJsonPath('data.items.0.legacy_counted_units', 1)->assertJsonPath('data.totals.0.promo_sales', '160.00')
            ->assertJsonPath('data.totals.0.discount_cost', '40.00')->assertJsonPath('data.totals.0.currency_id', 3);
    }

    private function campaign(Tenant $tenant, bool $published = false): FlashSale
    {
        return FlashSale::create([
            'tenant_id' => $tenant->id, 'status' => FlashSaleStatus::DRAFT,
            'starts_at' => now()->addMinute(), 'ends_at' => now()->addHour(),
            'published_at' => $published ? now() : null, 'accepts_vendor_proposals' => 1,
        ]);
    }

    private function seller(Tenant $tenant): array
    {
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        TenantVendor::create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2]);
        $role = VendorRole::create(['vendor_id' => $vendor->id, 'permission_type' => 1]);
        $seller = VendorAdmin::factory()->create(['vendor_id' => $vendor->id, 'role_id' => $role->id, 'is_active' => 1, 'blocked' => 0]);
        $product = Product::factory()->create([
            'tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => ProductStatus::ACTIVE, 'published_at' => now()->subMinute(),
        ]);
        $variant = ProductVariant::factory()->create(['tenant_id' => $tenant->id, 'product_id' => $product->id, 'price' => '100.00', 'is_active' => 1]);

        return [$seller, $variant];
    }
}
