<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Product\Database\Factories\ProductFactory;
use Modules\Tenant\Database\Factories\TenantFactory;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\TenantAdmin\Database\Factories\TenantAdminFactory;
use Tests\TestCase;

class TenantProductPriceVariantTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_price_writes_only_accept_variants_from_the_current_catalog(): void
    {
        $tenant = TenantFactory::new()->create();
        $otherTenant = TenantFactory::new()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
        ]);
        $admin = TenantAdminFactory::new()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $ownVariant = $this->createVariant($tenant->id);
        $otherVariant = $this->createVariant($otherTenant->id);
        $missingVariant = max($ownVariant, $otherVariant) + 1;
        $url = '/api/tenant/v1/product-prices';
        $payload = [
            'type' => ProductPriceType::REGULAR->value,
            'price' => '19.99',
            'min_quantity' => 1,
        ];

        $this->actingAs($admin, 'tenant-api');

        $this->postJson($url, $payload + ['variant_id' => $ownVariant])->assertCreated();
        $priceId = DB::table('product_prices')->where('variant_id', $ownVariant)->value('id');
        $this->assertNotNull($priceId);
        $this->putJson($url.'/'.$priceId, ['variant_id' => $ownVariant, 'price' => '20.00'])->assertOk();

        $missing = $this->postJson($url, $payload + ['variant_id' => $missingVariant]);
        $missing->assertNotFound()->assertJsonStructure(['errors' => ['variant_id']]);
        $this->postJson($url, $payload + ['variant_id' => $otherVariant])
            ->assertNotFound()
            ->assertExactJson($missing->json());
        $this->putJson($url.'/'.$priceId, ['variant_id' => $otherVariant])
            ->assertNotFound()
            ->assertExactJson($missing->json());

        $this->assertDatabaseHas('product_prices', ['id' => $priceId, 'variant_id' => $ownVariant]);
        $this->assertDatabaseMissing('product_prices', ['variant_id' => $otherVariant]);
    }

    private function createVariant(int $tenantId): int
    {
        $product = ProductFactory::new()->create(['tenant_id' => $tenantId]);

        return DB::table('product_variants')->insertGetId([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'price' => '19.99',
        ]);
    }
}
