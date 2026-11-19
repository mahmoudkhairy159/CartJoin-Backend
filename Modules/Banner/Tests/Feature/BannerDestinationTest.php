<?php

declare(strict_types=1);

namespace Modules\Banner\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Banner\App\Contracts\BannerDestinationServiceInterface;
use Modules\Banner\App\Enums\BannerDestinationType;
use Modules\Category\App\Models\Category;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

class BannerDestinationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_picker_only_lists_available_destinations_in_its_workspace(): void
    {
        $tenant = $this->tenant('A', '+201000009510');
        $other = $this->tenant('B', '+201000009511');
        $allowed = $this->category($tenant, 'Active Linen', 'active-linen');
        $inactive = $this->category($tenant, 'Hidden Linen', 'hidden-linen', false);
        $foreign = $this->category($other, 'Foreign Linen', 'foreign-linen');
        $path = '/api/tenant/v1/banners/destinations?type=category';

        $this->getJson($path)->assertUnauthorized();

        $this->actingAs($this->tenantAdmin($tenant), 'tenant-api')
            ->getJson($path.'&search=Linen&tenant_id='.$other->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $allowed->id)
            ->assertJsonPath('data.0.label', 'Active Linen')
            ->assertJsonPath('data.0.url', '/shop?categoryId='.$allowed->id);

        foreach ([$inactive->id, $foreign->id] as $id) {
            $this->getJson($path.'&id='.$id)->assertNotFound();
        }

        $this->postJson('/api/tenant/v1/banners', [
            'en' => ['title' => 'Linen'],
            'ar' => ['title' => 'كتان'],
            'placement' => 1,
            'is_active' => 1,
            'destination_id' => $allowed->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['destination_id']);
    }

    public function test_destination_does_not_fall_back_to_a_saved_url_when_the_target_is_unavailable(): void
    {
        $tenant = $this->tenant('A', '+201000009510');
        $category = $this->category($tenant, 'Active Linen', 'active-linen');
        $destinations = app(BannerDestinationServiceInterface::class);
        $write = $destinations->prepareWrite(['destination_type' => 'category', 'destination_id' => $category->id], $tenant->id);

        $this->assertSame(BannerDestinationType::CATEGORY, $write['destination_type']);
        $this->assertSame('/shop?categoryId='.$category->id, $write['link_url']);

        $category->update(['is_active' => 0]);

        $this->assertNull($destinations->publicUrl($tenant->id, BannerDestinationType::CATEGORY, $category->id, $write['link_url']));
        $this->assertSame('/shop', $destinations->publicUrl($tenant->id, null, null, '/shop'));
    }

    public function test_writing_an_unavailable_destination_returns_a_field_error(): void
    {
        $tenant = $this->tenant('A', '+201000009510');
        $other = $this->tenant('B', '+201000009511');
        $category = $this->category($other, 'Foreign Linen', 'foreign-linen');

        try {
            app(BannerDestinationServiceInterface::class)->prepareWrite([
                'destination_type' => 'category',
                'destination_id' => $category->id,
            ], $tenant->id);
            $this->fail('The destination from another workspace was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('destination_id', $error->errors());
        }
    }

    private function tenant(string $suffix, string $phone): Tenant
    {
        return Tenant::create([
            'code' => 'BANNER_DEST_'.$suffix,
            'email' => 'destination-'.$suffix.'@example.test',
            'phone' => $phone,
            'is_active' => 1,
        ]);
    }

    private function tenantAdmin(Tenant $tenant): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
        ]);

        return TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => 'Banner destination operator',
            'username' => 'banner-destination',
            'email' => 'banner-destination@example.test',
            'phone' => '+201000009512',
            'password' => 'local-fixture-password',
            'is_active' => 1,
        ]);
    }

    private function category(Tenant $tenant, string $name, string $slug, bool $active = true): Category
    {
        return Category::create([
            'tenant_id' => $tenant->id,
            'is_active' => (int) $active,
            'en' => ['name' => $name, 'slug' => $slug],
        ]);
    }
}
