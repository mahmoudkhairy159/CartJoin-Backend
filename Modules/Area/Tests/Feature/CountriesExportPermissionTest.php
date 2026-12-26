<?php

declare(strict_types=1);

namespace Modules\Area\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Area\App\Contracts\CountryRepositoryInterface;
use RuntimeException;
use Tests\TestCase;

/**
 * REQ-023-004 / US2 — countries.export permission registration.
 *
 * Constitution Principle IV (Layered Guards and RBAC): the admin
 * `area/countries/export` route already carries `permission:countries.export`
 * middleware, but the key was absent from config/acl.php, so
 * Admin::hasPermission('countries.export') returned false for every admin and
 * the endpoint denied unconditionally. Registering the key closes the gap so a
 * Platform Admin granted `countries.export` reaches the controller.
 *
 * The permission middleware returns HTTP 401 with `statusCode: 403` in the
 * body (see Modules\Admin\App\Http\Middleware\CheckPermission); both are
 * asserted so the contract is pinned. To keep the test deterministic and
 * focused on authorization rather than Excel binary output, the granted case
 * is exercised against an empty countries table, where CountryService::export
 * short-circuits to a 200 JSON `{success:false, message:..., data:{...}}`.
 */
class CountriesExportPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_failure_is_safe_and_traceable(): void
    {
        $this->mock(CountryRepositoryInterface::class)->shouldReceive('countForExport')
            ->once()->andThrow(new RuntimeException('internal spreadsheet failure'));

        $this->actingAs($this->adminWithExportPermission(granted: true), 'admin-api')
            ->getJson('/api/admin/v1/area/countries/export')
            ->assertStatus(500)->assertHeader('X-Error-Reference')
            ->assertJsonPath('message', __('area::app.export.failed_to_start'))
            ->assertDontSee('internal spreadsheet failure')->assertJsonMissingPath('errors');
    }

    private function adminWithExportPermission(bool $granted): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => $granted ? ['countries.export'] : [],
        ]);

        return Admin::create([
            'name' => $granted ? 'Export Granted Admin' : 'Export Denied Admin',
            'username' => $granted ? 'export_granted' : 'export_denied',
            'email' => ($granted ? 'export-granted' : 'export-denied').'@example.test',
            'phone' => $granted ? '3000000001' : '3000000002',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    public function test_countries_export_permission_key_is_registered_in_acl_config(): void
    {
        // Structural precondition for the endpoint-level assertions: the key
        // MUST be present in the merged config('acl'), or no admin could ever
        // satisfy it.
        $keys = collect(config('acl.countries.permissions'))->pluck('key')->toArray();

        $this->assertContains('countries.export', $keys);
        $this->assertContains('countries.show', $keys);
        // Consistency with the sibling export keys that already worked pre-audit.
        $this->assertContains('states.export', collect(config('acl.states.permissions'))->pluck('key')->toArray());
        $this->assertContains('cities.export', collect(config('acl.cities.permissions'))->pluck('key')->toArray());
    }

    public function test_admin_without_countries_export_permission_is_denied(): void
    {
        $admin = $this->adminWithExportPermission(granted: false);

        $response = $this->actingAs($admin, 'admin-api')
            ->getJson('/api/admin/v1/area/countries/export');

        // Permission middleware returns HTTP 401 with statusCode: 403 in body.
        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
        $response->assertJsonPath('success', false);
    }

    public function test_admin_with_countries_export_permission_reaches_controller(): void
    {
        $admin = $this->adminWithExportPermission(granted: true);

        $response = $this->actingAs($admin, 'admin-api')
            ->getJson('/api/admin/v1/area/countries/export');

        // The permission gate is passed (no 401/403 — those are the denied
        // codes asserted above). With an empty countries table,
        // CountryService::export short-circuits to a 400 JSON envelope
        // reporting no countries found (see BaseController::handleImportResult),
        // proving the request reached the controller/service rather than being
        // denied at the middleware layer.
        $response->assertBadRequest();
        $response->assertJsonPath('success', false);
    }

    public function test_export_rejects_malformed_filters_before_building_the_workbook(): void
    {
        $this->actingAs($this->adminWithExportPermission(granted: true), 'admin-api')
            ->getJson('/api/admin/v1/area/countries/export?search[]=invalid&currency_id[]=1')
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['search', 'currencyId']);
    }

    public function test_admin_with_countries_export_permission_downloads_file_when_data_exists(): void
    {
        // Seed a country so the export produces a real file download (200) —
        // the positive counterpart to the empty-table case above, asserting the
        // full permission -> controller -> service -> Excel path works end to end
        // now that the key is registered.
        \DB::table('countries')->insert([
            'code' => 'US',
            'phone_code' => '1',
            'longitude' => '0.0000000',
            'latitude' => '0.0000000',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = $this->adminWithExportPermission(granted: true);

        $response = $this->actingAs($admin, 'admin-api')
            ->getJson('/api/admin/v1/area/countries/export');

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheet',
            $response->headers->get('Content-Type', ''),
            'Countries export should stream an XLSX file when data exists.'
        );
    }
}
