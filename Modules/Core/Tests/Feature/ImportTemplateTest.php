<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Imports\UsersImportPreview;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ImportTemplateTest extends TestCase
{
    use RefreshDatabase;

    public static function catalogues(): array
    {
        return [
            'admin' => ['admin', [
                'users' => 'import-users.xlsx',
                'admins' => 'import-admins.xlsx',
                'tenants' => 'import-tenant.xlsx',
                'tenant-admins' => 'import-tenant-admins.xlsx',
            ]],
            'tenant' => ['tenant', [
                'users' => 'tenant/import-users.xlsx',
                'tenant-admins' => 'tenant/import-tenant-admins.xlsx',
            ]],
        ];
    }

    #[DataProvider('catalogues')]
    public function test_the_catalogue_and_download_require_authentication_and_a_grant(string $scope, array $templates): void
    {
        $index = "/api/$scope/v1/import-templates";
        $download = $index.'/'.array_key_first($templates);
        $this->getJson($index)->assertUnauthorized();
        $this->getJson($download)->assertUnauthorized();

        $this->signIn($scope, []);
        $this->getJson($index)->assertForbidden();
        $this->getJson($download)->assertForbidden();
    }

    #[DataProvider('catalogues')]
    public function test_every_advertised_key_serves_the_expected_workbook(string $scope, array $templates): void
    {
        $this->signIn($scope, ['import-templates.show']);
        $index = "/api/$scope/v1/import-templates";
        $catalogue = $this->getJson($index)->assertOk()->assertJsonPath('success', true)->json('data');
        $this->assertSame(array_keys($templates), array_column($catalogue, 'key'));

        foreach ($catalogue as $entry) {
            $key = $entry['key'];
            $filename = $templates[$key];
            $this->assertSame($filename, $entry['filename']);
            $this->assertSame($key === 'tenant-admins' ? 'Tenant Admins' : ucfirst($key), $entry['name']);
            $this->assertSame(url("$index/$key"), $entry['download_url']);
            $response = $this->get($entry['download_url'])->assertOk()->assertDownload(basename($filename))
                ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertSame(realpath(public_path("import-templates/$filename")), $response->getFile()->getRealPath());
        }
    }

    public function test_only_catalogue_keys_can_be_downloaded_and_a_missing_file_is_distinct(): void
    {
        $this->signIn('tenant', ['import-templates.show']);
        $index = '/api/tenant/v1/import-templates';
        foreach (['admins', 'tenants', 'unknown', 'import-users.xlsx'] as $key) {
            $this->getJson("$index/$key")->assertNotFound()
                ->assertJsonPath('message', __('core::app.import-templates.not-found'))
                ->assertJsonPath('statusCode', 404);
        }

        $this->app->usePublicPath(__DIR__);
        $this->getJson("$index/users")->assertNotFound()
            ->assertJsonPath('message', __('core::app.import-templates.file-missing'));
    }

    public function test_the_tenant_user_sheet_has_only_headings_accepted_by_the_scoped_importer(): void
    {
        $this->signIn('tenant', ['import-templates.show']);
        $file = $this->get('/api/tenant/v1/import-templates/users')->assertOk()->getFile();
        $workbook = IOFactory::load($file->getPathname());
        $this->assertSame(1, $workbook->getSheetCount());
        $sheet = $workbook->getActiveSheet();
        $this->assertSame(1, $sheet->getHighestDataRow());
        $headings = $sheet->toArray()[0];
        $this->assertSame(['name', 'username', 'email', 'phone', 'status', 'blocked', 'preferable_language'], $headings);

        $preview = new UsersImportPreview(tenantId: auth('tenant-api')->user()->tenant_id);
        $preview->collection(collect([collect(array_combine($headings, [
            'Sample Customer', 'sampleuser', 'sample@example.test', '+12025550123', 1, 0, 'en',
        ]))]));
        $this->assertSame([], $preview->getStats()['errors']);
        $this->assertSame(1, $preview->getStats()['created']);
    }

    private function signIn(string $scope, array $permissions): void
    {
        if ($scope === 'admin') {
            $this->actingAs(Admin::factory()->withPermissions($permissions)->create(), 'admin-api');

            return;
        }

        $tenant = Tenant::factory()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => $permissions,
        ]);
        $this->actingAs(TenantAdmin::factory()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
        ]), 'tenant-api');
    }
}
