<?php

declare(strict_types=1);

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Payment\Database\Factories\PaymentGatewayFactory;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\Database\Factories\ProductFactory;
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingZone;
use Modules\Tenant\Database\Factories\TenantFactory;
use Modules\User\Database\Factories\UserFactory;
use Modules\Vendor\Database\Factories\TenantVendorFactory;
use Modules\Vendor\Database\Factories\VendorFactory;

require_once __DIR__.'/bootstrap.php';

check(DB::select('SHOW TABLES') === [], 'A new empty test database is required');
check(Artisan::call('migrate', ['--path' => ['database/migrations'], '--force' => true]) === 0, Artisan::output());
check(Artisan::call('module:migrate-ordered') === 0, Artisan::output());

check(! DB::table('tenants')->exists(), 'Refusing to seed a populated database');
DB::transaction(function (): void {
    $currency = Currency::create(['code' => 'EGP', 'name' => 'Egyptian Pound', 'symbol' => 'EGP', 'exchange_rate' => '1.00', 'is_active' => 1]);
    $country = Country::create(['code' => 'EG', 'phone_code' => '20', 'latitude' => '30', 'longitude' => '31', 'currency_id' => $currency->id, 'en' => ['name' => 'Egypt']]);
    $state = State::create(['country_id' => $country->id, 'code' => 'C', 'en' => ['name' => 'Cairo']]);
    City::create(['country_id' => $country->id, 'state_id' => $state->id, 'en' => ['name' => 'Cairo']]);

    $tenant = TenantFactory::new()->create(['code' => 'checkout-race', 'name' => 'Checkout Test Store', 'slug' => 'checkout-race']);
    check($tenant->id === 1, 'Use a freshly migrated database');
    app(TenantContextInterface::class)->initialize($tenant, Surface::CUSTOMER, Origin::UNIT_OF_WORK);
    $store = ['tenant_id' => $tenant->id];
    DB::table('tenant_settings')->updateOrInsert($store, ['currency_id' => $currency->id, 'vendor_marketplace_enabled' => 1]);
    UserFactory::new()->create($store + ['username' => 'test_buyer', 'phone' => '201012345677', 'email' => 'buyer@example.test', 'password' => 'TestBuyer@123']);
    PaymentGatewayFactory::new()->cod()->create($store);
    $zone = ShippingZone::create($store + ['is_active' => 1, 'en' => ['name' => 'Egypt']]);
    DB::table('shipping_zone_regions')->insert(['shipping_zone_id' => $zone->id, 'regionable_type' => Country::class, 'regionable_id' => $country->id]);
    ShippingMethod::create($store + ['shipping_zone_id' => $zone->id, 'type' => ShippingMethodType::FREE, 'is_active' => 1, 'en' => ['name' => 'Free shipping']]);

    foreach ([1, 2] as $id) {
        $vendor = VendorFactory::new()->create(['name' => "Vendor $id", 'email' => "vendor$id@example.test"]);
        TenantVendorFactory::new()->create($store + ['vendor_id' => $vendor->id]);
        $product = ProductFactory::new()->create($store + [
            'vendor_id' => $vendor->id, 'name' => "Test Notebook $id", 'slug' => "race-$id",
            'status' => ProductStatus::ACTIVE, 'published_at' => now()->subMinute(),
        ]);
        $variant = $product->variants()->sole();
        $variant->update(['price' => '10.00', 'is_active' => 1]);
        check($variant->id === $id, 'Use a freshly migrated database');
        app(InventoryServiceInterface::class)->initBalance($variant)->update(['on_hand' => 100]);
    }
});

printf("MySQL %s, %d migrations. Store 1, variants 1 and 2, COD, free shipping to Cairo, EG.\n", $server->version, DB::table('migrations')->count());
