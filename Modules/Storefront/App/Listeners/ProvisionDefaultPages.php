<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Tenant\App\Models\Tenant;
use Throwable;

/**
 * Seeds each new tenant's storefront with default CMS pages and a main menu
 * (REQ-073-007 / research R6), mirroring Modules\Settings' synchronous
 * `ProvisionTenantSettings` pattern.
 *
 * `documentation/modules/storefront.md` lines 163-171 require that every new
 * tenant opens with About / Terms / Privacy / Contact pages and a main menu.
 * Because CMS's `CmsPageService::createOne()` stamps tenant_id from the
 * authenticated tenant-admin guard (which is absent during tenant creation),
 * the listener writes through the CMS models directly inside a transaction,
 * explicitly stamping tenant_id from the created-Tenant event payload
 * (Principle I — tenant_id never from the request body).
 *
 * Pages start as `draft` so none can go live by accident (REQ-043-001
 * invariant). Idempotent: a slug/location already present for the tenant is
 * left untouched, so re-running provisioning (or a duplicated event) creates
 * no duplicates. Failure is logged, never re-thrown — a provisioning failure
 * must not roll back tenant creation.
 */
class ProvisionDefaultPages
{
    /**
     * The default pages every tenant opens with. Title + slug per the doc's
     * pre-seeded-templates section; content is empty for the tenant to fill.
     *
     * @return array<int, array{slug: string, title: string}>
     */
    protected function defaultPages(): array
    {
        return [
            ['slug' => 'about', 'title' => 'About Us'],
            ['slug' => 'terms', 'title' => 'Terms & Conditions'],
            ['slug' => 'privacy', 'title' => 'Privacy Policy'],
            ['slug' => 'contact', 'title' => 'Contact Us'],
        ];
    }

    /**
     * @param  array<int, mixed>  $payload
     */
    public function handle(string|Tenant $event, array $payload = []): void
    {
        $tenant = $event instanceof Tenant ? $event : ($payload[0] ?? null);

        if (! $tenant instanceof Tenant) {
            return;
        }

        $tenantId = (int) $tenant->id;

        try {
            DB::transaction(function () use ($tenantId): void {
                $this->seedPages($tenantId);
                $this->seedMainMenu($tenantId);
            });
        } catch (Throwable $e) {
            // Never roll back tenant creation for a provisioning failure.
            Log::error('storefront.default_pages_provision_failed', [
                'tenant_id' => $tenantId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    protected function seedPages(int $tenantId): void
    {
        foreach ($this->defaultPages() as $page) {
            // Idempotent: skip if this tenant already owns the slug.
            $exists = CmsPage::query()
                ->where('tenant_id', $tenantId)
                ->where('slug', $page['slug'])
                ->exists();

            if ($exists) {
                continue;
            }

            CmsPage::create([
                'tenant_id' => $tenantId,
                'slug' => $page['slug'],
                'status' => CmsPageStatus::DRAFT,
                'sort_order' => 0,
                'en' => [
                    'title' => $page['title'],
                    'slug' => $page['slug'],
                    'content' => null,
                ],
            ]);
        }
    }

    protected function seedMainMenu(int $tenantId): void
    {
        $exists = NavigationMenu::withoutActiveScope()
            ->where('tenant_id', $tenantId)
            ->whereIn('location', ['header', 'main-menu'])
            ->exists();

        if ($exists) {
            return;
        }

        NavigationMenu::create([
            'tenant_id' => $tenantId,
            'location' => 'header',
            'is_active' => 1,
            'en' => [
                'name' => 'Main Menu',
                'slug' => 'header',
            ],
            'ar' => [
                'name' => 'القائمة الرئيسية',
                'slug' => 'main-menu-ar',
            ],
        ]);
    }
}
