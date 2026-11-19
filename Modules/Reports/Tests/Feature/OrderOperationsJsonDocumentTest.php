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
use Modules\Reports\App\Contracts\OrderOperationsAggregateInterface;
use Modules\Reports\App\Contracts\OrderOperationsReportServiceInterface;
use Modules\Reports\App\Jobs\ExportOrderOperations;
use Modules\Reports\App\Jobs\GenerateOrderOperations;
use Modules\Reports\App\Support\OrderOperationsAccumulator;
use Modules\Reports\App\Support\OrderOperationsJsonDocument;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OrderOperationsJsonDocumentTest extends TestCase
{
    use RefreshDatabase;

    public static function scopes(): array
    {
        return [['admin', false], ['tenant', false], ['vendor', false], ['vendor', true]];
    }

    #[DataProvider('scopes')]
    public function test_real_http_and_private_download_preserve_empty_dictionaries(string $role, bool $monitored): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T10:00:00Z'));
        Queue::fake([GenerateOrderOperations::class, ExportOrderOperations::class]);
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
        $report = new OrderOperationsAccumulator($role === 'admin' ? null : $tenant->id, $vendorId, CarbonImmutable::parse('2026-11-19T00:00:00Z'));
        foreach (['placed', 'events', 'due'] as $population) {
            $report->sourceCoverage(['complete' => true], $population);
        }
        if ($monitored) {
            $row = ['order_id' => 1, 'tenant_id' => $tenant->id, 'vendor_id' => $vendorId,
                'placement' => ['occurred_at' => '2026-11-10T09:00:00Z', 'recorded_at' => '2026-11-10T09:00:00Z', 'initial_status' => 'pending'],
                'lifecycle' => [], 'coverage' => ['owner_proven' => true, 'placement_proven' => true, 'lifecycle_complete' => true],
                'is_test' => false, 'provenance_known' => true];
            $report->placed($row, ['state' => 'incomplete', 'is_test' => false, 'coverage_complete' => true], ['reason' => 'monitored']);
        }
        $data = $report->result();
        self::assertSame([], $data['sla']['unmonitored_placed_orders']);
        $this->mock(OrderOperationsAggregateInterface::class)->shouldReceive('generateAt')->once()->andReturn($data);
        $base = '/api/'.$role.'/v1/reports/order-operations';
        $period = ['from' => '2026-11-10', 'to' => '2026-11-10'];
        $this->postJson($base.'/generate', $period)->assertStatus(202);
        $service = app(OrderOperationsReportServiceInterface::class);
        Queue::pushed(GenerateOrderOperations::class)->first()->handle($service);
        $response = $this->getJson($base.'?'.http_build_query($period))->assertOk();
        $http = json_decode($response->getContent(), false, 512, JSON_THROW_ON_ERROR);
        $this->assertDictionaries($http->data->data, $monitored);
        $id = $this->postJson($base.'/export', $period)->assertStatus(202)->json('data.job_id');
        Queue::pushed(ExportOrderOperations::class)->first()->handle($service);
        $this->getJson($base.'/exports/'.$id)->assertOk()->assertJsonPath('data.status', 'ready');
        $download = $this->get($base.'/exports/'.$id.'/download')->assertOk();
        $bytes = file_get_contents($download->baseResponse->getFile()->getPathname());
        $export = json_decode($bytes, false, 512, JSON_THROW_ON_ERROR);
        $this->assertDictionaries($export->data, $monitored);
        self::assertEquals($http->data->data, $export->data);
        // Optional private acceptance fixtures are captured only from actual serialized route responses.
        if (getenv('CARTJOIN_REPORT_WIRE_CAPTURE_DIRECTORY') !== false) {
            $directory = realpath((string) getenv('CARTJOIN_REPORT_WIRE_CAPTURE_DIRECTORY'));
            self::assertSame(realpath(base_path('.capture-runtime')), $directory);
            $name = 'order-operations-'.$role.($monitored ? '-monitored' : '-empty');
            file_put_contents($directory.'/'.$name.'-http.json', $response->getContent());
            file_put_contents($directory.'/'.$name.'-export.json', $bytes);
        }
    }

    public static function dictionaries(): array
    {
        return [['lifecycle_as_of', 'by_state'], ['sla', 'unmonitored_placed_orders'], ['coverage', 'source_populations']];
    }

    #[DataProvider('dictionaries')]
    public function test_only_empty_maps_are_restored_and_nonempty_lists_are_rejected(string $section, string $key): void
    {
        $input = ['data' => [$section => [$key => []]], 'unrelated_list' => []];
        $output = OrderOperationsJsonDocument::normalize($input);
        self::assertInstanceOf(\stdClass::class, $output['data'][$section][$key]);
        self::assertSame([], $output['unrelated_list']);
        self::assertSame([], $input['data'][$section][$key]);
        self::assertSame(['known' => 1], OrderOperationsJsonDocument::normalize(['data' => [$section => [$key => ['known' => 1]]]])['data'][$section][$key]);
        $this->expectException(\DomainException::class);
        OrderOperationsJsonDocument::normalize(['data' => [$section => [$key => ['invalid-list-value']]]]);
    }

    private function assertDictionaries(object $data, bool $monitored): void
    {
        self::assertInstanceOf(\stdClass::class, $data->sla->unmonitored_placed_orders);
        self::assertSame([], get_object_vars($data->sla->unmonitored_placed_orders));
        self::assertInstanceOf(\stdClass::class, $data->lifecycle_as_of->by_state);
        self::assertInstanceOf(\stdClass::class, $data->coverage->source_populations);
        self::assertSame($monitored ? 1 : 0, $data->population->orders);
        if (! $monitored) {
            self::assertSame([], get_object_vars($data->lifecycle_as_of->by_state));
            self::assertNull($data->cancellation->observed_share_pct);
            self::assertNull($data->sla->on_time_share_pct);
        }
    }
}
