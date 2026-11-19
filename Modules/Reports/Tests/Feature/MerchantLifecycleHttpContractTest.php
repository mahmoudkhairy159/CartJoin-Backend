<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Reports\App\Contracts\MerchantLifecycleAggregateInterface;
use Modules\Reports\App\Contracts\MerchantLifecycleReportServiceInterface;
use Modules\Reports\App\Jobs\ExportMerchantLifecycle;
use Modules\Reports\App\Jobs\GenerateMerchantLifecycle;
use Modules\Reports\App\Support\MerchantLifecycleAccumulator;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MerchantLifecycleHttpContractTest extends TestCase
{
    use RefreshDatabase;

    public static function roles(): array
    {
        return [['admin'], ['tenant'], ['vendor']];
    }

    #[DataProvider('roles')]
    public function test_guarded_persisted_snapshot_and_private_export_keep_finite_dictionaries_and_role_units(string $role): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        Queue::fake([GenerateMerchantLifecycle::class, ExportMerchantLifecycle::class]);
        Storage::fake('local');
        $tenant = Tenant::factory()->create();
        $vendorId = null;
        if ($role === 'admin') {
            app(TenantContextInterface::class)->end();
            $actor = Admin::factory()->superAdmin()->create();
        } elseif ($role === 'tenant') {
            $permission = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
            $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $permission->id]);
        } else {
            $vendorId = Vendor::factory()->create()->id;
            DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendorId,
                'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
            $actor = VendorAdmin::factory()->forVendor($vendorId)->create();
        }
        $this->actingAs($actor, $role.'-api');
        if ($role !== 'admin') {
            $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        }
        $report = new MerchantLifecycleAccumulator($vendorId !== null, CarbonImmutable::parse('2026-11-19T00:00:00Z'));
        $source = $role === 'vendor' ? 'workspaces' : 'businesses';
        $report->coverage($source, ['complete' => true]);
        $report->merchant($source, ['tenant_id' => $tenant->id, 'vendor_id' => $vendorId, 'occurred_at' => '2026-08-01T00:00:00Z',
            'recorded_at' => '2026-08-01T00:00:00Z', 'is_test' => false, 'provenance_known' => true, 'baseline_proven' => true, 'coverage' => ['complete' => true]], [], ['2026-08', '2026-09'], true);
        $this->mock(MerchantLifecycleAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($report->result());
        $base = '/api/'.$role.'/v1/reports/merchant-lifecycle';
        $period = ['from_month' => '2026-08', 'to_month' => '2026-10'];
        $this->postJson($base.'/generate', $period)->assertStatus(202);
        $service = app(MerchantLifecycleReportServiceInterface::class);
        Queue::pushed(GenerateMerchantLifecycle::class)->first()->handle($service);
        $response = $this->getJson($base.'?'.http_build_query($period))->assertOk();
        $http = json_decode($response->getContent(), false, 512, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $http->data->data->coverage->sources);
        self::assertInstanceOf(\stdClass::class, $http->data->data->billing_recovery->episodes);
        self::assertInstanceOf(\stdClass::class, $http->data->data->billing_recovery->event_counts);
        self::assertInstanceOf(\stdClass::class, $http->data->data->activation->businesses->milestones);
        self::assertSame(1, $http->data->data->{$source}->count);
        if ($role === 'vendor') {
            self::assertFalse($http->data->data->applications->applicable);
            self::assertNull($http->data->data->businesses->count);
            self::assertSame([], get_object_vars($http->data->data->billing_recovery->episodes));
            self::assertSame([], get_object_vars($http->data->data->activation->businesses->milestones));
            self::assertSame(['workspaces'], array_keys(get_object_vars($http->data->data->coverage->sources)));
        }
        $id = $this->postJson($base.'/export', $period)->assertStatus(202)->json('data.job_id');
        Queue::pushed(ExportMerchantLifecycle::class)->first()->handle($service);
        $this->getJson($base.'/exports/'.$id)->assertJsonPath('data.status', 'ready');
        $download = $this->get($base.'/exports/'.$id.'/download')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $bytes = file_get_contents($download->baseResponse->getFile()->getPathname());
        $export = json_decode($bytes, false, 512, JSON_THROW_ON_ERROR);
        self::assertEquals($http->data->data, $export->data);
        if (getenv('CARTJOIN_REPORT_WIRE_CAPTURE_DIRECTORY') !== false) {
            $directory = realpath((string) getenv('CARTJOIN_REPORT_WIRE_CAPTURE_DIRECTORY'));
            self::assertSame(realpath(base_path('.capture-runtime')), $directory);
            file_put_contents($directory.'/merchant-lifecycle-'.$role.'-http.json', $response->getContent());
            file_put_contents($directory.'/merchant-lifecycle-'.$role.'-export.json', $bytes);
        }
    }
}
