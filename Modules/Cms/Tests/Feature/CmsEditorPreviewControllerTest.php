<?php

declare(strict_types=1);

namespace Modules\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Role;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Tenant\App\Enums\TenantDomainStatus;

class CmsEditorPreviewControllerTest extends CmsTestCase
{
    public function test_tenant_preview_context_uses_claim_and_returns_only_origin_and_storefront_key(): void
    {
        config(['storefront.preview_origins' => [
            $this->tenantA->id => 'https://store-a.example.test/',
            $this->tenantB->id => 'https://store-b.example.test',
        ]]);
        $key = app(StorefrontDesignServiceInterface::class)->previewTenantKey($this->tenantA->id);
        $url = '/api/tenant/v1/cms/editor-preview?kind=pages&tenant_id='.$this->tenantB->id;
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson($url, ['X-Tenant-Id' => (string) $this->tenantB->id])
            ->assertNotFound();

        // A query parameter cannot override the authenticated tenant.
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('data', ['preview_url' => 'https://store-a.example.test', 'preview_tenant_key' => $key])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_tenant_preview_checks_resource_permission_and_record_ownership(): void
    {
        $creator = $this->deniedTenantAdmin($this->tenantA);
        $creator->role->update(['permissions' => ['content-blocks.create']]);
        $this->actingAs($creator, 'tenant-api')
            ->getJson('/api/tenant/v1/cms/editor-preview?kind=content-blocks')->assertOk();
        $this->getJson('/api/tenant/v1/cms/editor-preview?kind=navigation-menus')->assertForbidden();

        $local = $this->createContentBlock($this->tenantA->id);
        $foreign = $this->createContentBlock($this->tenantB->id);
        $this->getJson('/api/tenant/v1/cms/editor-preview?kind=content-blocks&id='.$local->id)->assertForbidden();
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/cms/editor-preview?kind=content-blocks&id='.$foreign->id)->assertNotFound();
    }

    public function test_platform_admin_access_depends_on_the_authorized_record_and_central_permission(): void
    {
        config(['storefront.preview_origins' => [
            $this->tenantB->id => 'https://store-b.example.test',
        ]]);
        $page = $this->createPage($this->tenantB->id, 'private-preview');
        $url = '/api/admin/v1/cms/editor-preview?kind=pages&id='.$page->id;
        $key = app(StorefrontDesignServiceInterface::class)->previewTenantKey($this->tenantB->id);

        $this->actingAs($this->platformAdmin, 'admin-api')->getJson($url)->assertOk()
            ->assertJsonPath('data', ['preview_url' => 'https://store-b.example.test', 'preview_tenant_key' => $key]);

        $this->platformAdmin->role->update([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['cms-pages.show'],
        ]);
        $this->actingAs($this->platformAdmin, 'admin-api')->getJson($url)->assertForbidden();
        $this->getJson('/api/admin/v1/cms/editor-preview?kind=pages')->assertUnprocessable();
    }

    public function test_preview_origins_reject_paths_and_untrusted_http_hosts(): void
    {
        $url = '/api/tenant/v1/cms/editor-preview?kind=navigation-menus';
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        foreach (['https://store-a.example.test/page', 'http://store-a.example.test'] as $origin) {
            config(['storefront.preview_origins' => [$this->tenantA->id => $origin]]);
            $this->getJson($url)->assertOk()->assertJsonPath('data.preview_url', null);
        }
    }

    public function test_preview_uses_the_verified_storefront_when_no_override_is_configured(): void
    {
        config(['storefront.preview_origins' => []]);
        $host = 'verified-preview.example.test';
        DB::table('tenant_domains')->insert([
            'tenant_id' => $this->tenantA->id,
            'hostname' => $host,
            'verified_hostname' => $host,
            'verification_token' => Str::random(48),
            'status' => TenantDomainStatus::VERIFIED->value,
            'primary_tenant_id' => $this->tenantA->id,
        ]);
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/cms/editor-preview?kind=pages')
            ->assertOk()->assertJsonPath('data.preview_url', 'https://'.$host);
    }
}
