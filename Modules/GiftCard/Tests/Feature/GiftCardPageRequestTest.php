<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class GiftCardPageRequestTest extends TestCase
{
    use CreatesGiftCardFixtures, RefreshDatabase;

    public function test_platform_overview_validates_paging_and_retains_the_selected_store(): void
    {
        $card = $this->giftCardFixture();
        $this->giftCardFixture();
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api');
        $path = '/api/admin/v1/gift-card-overview';

        $this->getJson($path.'?page[]=1&per_page=wrong')
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('statusCode', 422)
            ->assertJsonPath('message', __('validation.failed'))
            ->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($path.'?tenantId='.$card->tenant_id.'&perPage=2')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 2)
            ->assertJsonPath('data.summary.cards', 1);
    }

    public function test_customer_pages_reject_invalid_input_after_authentication_and_keep_size_limits(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $buyer->tenantCustomers()->firstOrCreate(['tenant_id' => $tenant->id]);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson('/api/user/v1/gift-card-purchases?page=-1')->assertUnauthorized();
        $this->actingAs($buyer, 'user-api');

        foreach (['gift-cards', 'gift-card-offers', 'gift-card-purchases'] as $path) {
            $url = '/api/user/v1/'.$path;
            $this->getJson($url.'?page=0&per_page[]=1')->assertUnprocessable()
                ->assertJsonValidationErrors(['page', 'per_page']);
            $this->getJson($url.'?perPage=1000')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
            $this->getJson($url)->assertOk()->assertJsonPath('data.pagination.per_page', $path === 'gift-card-purchases' ? 20 : 15);
        }
    }

    public function test_store_purchase_and_approval_pages_reject_malformed_pagination(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);

        foreach (['gift-card-purchases', 'gift-card-approvals'] as $path) {
            $this->getJson('/api/tenant/v1/'.$path.'?page[]=2&per_page=wrong')
                ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        }
    }
}
