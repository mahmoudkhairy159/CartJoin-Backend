<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Tenant\App\Models\Tenant;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class StorefrontDesignAssetTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_public_asset_is_immutable_and_matches_only_its_store_and_asset_kind(bool $enabled): void
    {
        config(['tenancy.enabled' => $enabled]);
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $other = Tenant::factory()->create(['is_active' => 1]);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $disk = Storage::fake('public');
        $file = '751400cd-4b90-48c8-9cad-d935948e84e5.png';
        $disk->put('storefront-design/'.$tenant->id.'/logo_url/'.$file, 'test-image');
        $disk->put('storefront-design/'.$tenant->id.'/private/'.$file, 'not-public');
        $disk->put('storefront-design/'.$other->id.'/logo_url/'.$file, 'other-store');
        $url = '/api/user/v1/storefront/design/assets/';
        $response = $this->get($url.$tenant->id.'/logo_url/'.$file)->assertOk();
        $this->assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        $this->assertSame('test-image', $response->streamedContent());
        $this->get($url.$tenant->id.'/private/'.$file)->assertNotFound();
        $this->get($url.$other->id.'/logo_url/'.$file)->assertNotFound();
        $this->get($url.$tenant->id.'/logo_url/file.txt')->assertNotFound();
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_guest_asset_respects_the_selected_host_without_headers(bool $enabled): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        config([
            'tenancy.enabled' => $enabled,
            'tenancy.storefront_channel_hosts' => ['shop.test' => $tenant->id],
        ]);
        $file = '751400cd-4b90-48c8-9cad-d935948e84e5.png';
        Storage::fake('public')->put('storefront-design/'.$tenant->id.'/logo_url/'.$file, 'test-image');
        $this->get('https://shop.test/api/user/v1/storefront/design/assets/'.$tenant->id.'/logo_url/'.$file)->assertOk();
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_headerless_image_on_a_central_host_requires_a_live_store_and_matching_selectors(bool $enabled): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $inactive = Tenant::factory()->create(['is_active' => 0]);
        $other = Tenant::factory()->create(['is_active' => 1]);
        config([
            'tenancy.enabled' => $enabled,
            'tenancy.central_http_hosts' => ['central.test'],
            'tenancy.storefront_channel_hosts' => ['other.test' => $other->id],
        ]);
        $file = '751400cd-4b90-48c8-9cad-d935948e84e5.png';
        $disk = Storage::fake('public');
        foreach ([$tenant, $inactive] as $store) {
            $disk->put('storefront-design/'.$store->id.'/logo_url/'.$file, 'test-image');
        }
        $url = fn (string $host, Tenant $store) => 'https://'.$host.'/api/user/v1/storefront/design/assets/'.$store->id.'/logo_url/'.$file;
        $this->get($url('central.test', $tenant))->assertOk();
        $this->get($url('central.test', $inactive))->assertNotFound();
        $this->get($url('other.test', $tenant))->assertNotFound();
        $this->get($url('unknown.test', $tenant))->assertNotFound();
    }
}
