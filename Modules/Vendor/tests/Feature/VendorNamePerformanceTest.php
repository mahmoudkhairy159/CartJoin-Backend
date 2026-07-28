<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * REQ-030-006 (MEDIUM) / US3 — eager-loading `vendor.translations` closes the
 * N+1 on the translatable `vendor.name` display across Admin/Tenant list/show
 * paths.
 *
 * Before this audit, those queries loaded `'vendor'` only, so each
 * `->vendor->name` access (resolved through `astrotomic/laravel-translatable`
 * against `vendor_translations`) fired an extra per-record query.
 *
 * This test asserts the tenant surface does not regress to a per-row
 * translation query: a tenant-vendor list with N associations must not issue
 * N additional translation queries.
 *
 * NOTE: per the human override in `prompt.md`, this test file is **written but
 * not executed** — it exists for a later human run.
 */
class VendorNamePerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'PERF_TENANT',
            'email' => 'perf@example.test',
            'phone' => '+1000000300',
            'is_active' => 1,
        ]);

        // A tenant admin with the permission to list tenant-vendors.
        $role = TenantRole::create([
            'tenant_id' => $this->tenant->id,
            'permission_type' => 'all',
        ]);

        $this->admin = TenantAdmin::create([
            'tenant_id' => $this->tenant->id,
            'role_id' => $role->id,
            'name' => 'Perf Admin',
            'username' => 'perf-admin',
            'email' => 'perf-admin@example.test',
            'phone' => '+1000000301',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        // Create a handful of approved vendors so the list has rows whose
        // translated `name` would otherwise N+1.
        for ($i = 1; $i <= 5; $i++) {
            $vendor = Vendor::create([
                'slug' => "perf-vendor-{$i}",
                'email' => "perf-vendor-{$i}@example.test",
                'phone' => "+1000001{$i}00",
                'is_active' => 1,
            ]);

            $vendor->translations()->create([
                'locale' => 'en',
                'name' => "Performance Vendor {$i}",
            ]);

            TenantVendor::create([
                'tenant_id' => $this->tenant->id,
                'vendor_id' => $vendor->id,
                'status' => TenantVendorStatus::APPROVED->value,
            ]);
        }
    }

    /**
     * Listing tenant-vendors must not issue one translation query per row.
     * The eager-load of `vendor.translations` collapses them into a single
     * `whereIn` query.
     */
    public function test_tenant_vendor_list_does_not_n_plus_one_on_vendor_name(): void
    {
        // Warm the query log, hit the list endpoint, then count translation
        // queries against `vendor_translations`. With the eager-load there is
        // exactly one such query regardless of row count.
        DB::enableQueryLog();

        $response = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-vendors');

        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();

        $translationQueries = collect($log)
            ->filter(fn ($entry) => str_contains($entry['query'], '`vendor_translations`'))
            ->count();

        // Eager-loaded list issues one translation query (the whereIn fetch),
        // never one per association. Allow a small ceiling for the show path.
        $this->assertLessThanOrEqual(
            1,
            $translationQueries,
            "Expected at most 1 vendor_translations query for a list, got {$translationQueries}."
        );
    }
}
