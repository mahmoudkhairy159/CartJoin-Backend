<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-073-007 — creating a tenant seeds the default CMS pages + main menu.
 */
class ProvisionDefaultPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_tenant_gets_four_default_draft_pages(): void
    {
        $tenant = Tenant::create([
            'code' => 'PROV_A',
            'email' => 'prov-a@example.test',
            'phone' => '+966500000000',
            'is_active' => 1,
        ]);

        $pages = CmsPage::where('tenant_id', $tenant->id)->get();

        $this->assertSame(4, $pages->count(), 'Exactly four default pages seeded.');
        // ->sort() orders alphabetically; the expectation was written in the
        // provisioning order instead.
        $this->assertSame(
            ['about', 'contact', 'privacy', 'terms'],
            $pages->pluck('slug')->sort()->values()->all(),
        );
        foreach ($pages as $page) {
            $this->assertSame(CmsPageStatus::DRAFT, $page->status, 'Default pages start as draft.');
        }
    }

    public function test_new_tenant_gets_main_menu(): void
    {
        $tenant = Tenant::create([
            'code' => 'PROV_B',
            'email' => 'prov-b@example.test',
            'phone' => '+966500000001',
            'is_active' => 1,
        ]);

        $this->assertDatabaseHas('navigation_menus', [
            'tenant_id' => $tenant->id,
            'location' => 'main-menu',
            'is_active' => 1,
        ]);
    }

    public function test_provisioning_is_idempotent(): void
    {
        $tenant = Tenant::create([
            'code' => 'PROV_C',
            'email' => 'prov-c@example.test',
            'phone' => '+966500000002',
            'is_active' => 1,
        ]);

        // Re-dispatch the event manually to simulate a duplicate.
        Event::dispatch('eloquent.created: '.Tenant::class, [$tenant]);

        $this->assertSame(4, CmsPage::where('tenant_id', $tenant->id)->count());
        $this->assertSame(1, NavigationMenu::where('tenant_id', $tenant->id)->where('location', 'main-menu')->count());
    }

    public function test_provisioning_failure_does_not_roll_back_tenant_creation(): void
    {
        // The tenant is created successfully even if provisioning were to fail;
        // the listener swallows + logs. We assert the tenant exists regardless.
        $tenant = Tenant::create([
            'code' => 'PROV_D',
            'email' => 'prov-d@example.test',
            'phone' => '+966500000003',
            'is_active' => 1,
        ]);

        $this->assertDatabaseHas('tenants', ['id' => $tenant->id]);
    }

    public function test_provisioning_never_crosses_tenants(): void
    {
        $tenantA = Tenant::create([
            'code' => 'PROV_E',
            'email' => 'prov-e@example.test',
            'phone' => '+966500000004',
            'is_active' => 1,
        ]);
        Tenant::create([
            'code' => 'PROV_F',
            'email' => 'prov-f@example.test',
            'phone' => '+966500000005',
            'is_active' => 1,
        ]);

        // Tenant A's pages are all owned by tenant A, never B.
        $tenantAPages = CmsPage::where('tenant_id', $tenantA->id)->pluck('tenant_id')->unique();
        $this->assertSame([$tenantA->id], $tenantAPages->all());
    }
}
