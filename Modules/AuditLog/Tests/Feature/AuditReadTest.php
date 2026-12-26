<?php

declare(strict_types=1);

namespace Modules\AuditLog\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class AuditReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_list_and_export_share_scope_validation_and_bounded_pagination(): void
    {
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $this->actingAs(Admin::create([
            'name' => 'Reviewer', 'username' => 'audit_reader', 'email' => 'audit@example.test',
            'phone' => '5300000013', 'password' => 'test-only', 'role_id' => $role->id, 'is_active' => 1,
        ]), 'admin-api');
        [$own, $foreign] = $this->records();
        $url = '/api/admin/v1/audit-logs';
        foreach (['tenant_id', 'tenantId'] as $selector) {
            $this->getJson($url.'?event=audit.read&per_page=200&'.$selector.'='.$own->tenant_id)
                ->assertOk()->assertJsonPath('data.pagination.per_page', 100)
                ->assertJsonFragment(['description' => $own->description])
                ->assertJsonMissing(['description' => $foreign->description]);
        }
        $range = ['dateRange' => ['2026-03-01 00:00:00', '2026-03-01 23:59:59.999999']];
        $this->getJson($url.'?'.http_build_query($range))->assertOk();
        foreach ([$url, $url.'/export'] as $endpoint) {
            $this->getJson($endpoint.'?tenantId=1&tenant_id=2')->assertUnprocessable();
            $this->assertInvalidDates($endpoint);
            $this->getJson($endpoint.'?tenant_id[]=42&event[]=bad&dateRange=not-a-pair')
                ->assertUnprocessable()->assertJsonValidationErrors(['tenant_id', 'event', 'dateRange']);
        }
    }

    public function test_tenant_scope_comes_from_the_session_and_exports_only_matching_rows(): void
    {
        [$own, $foreign] = $this->records();
        $role = TenantRole::create(['tenant_id' => $own->tenant_id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $own->tenant_id, 'role_id' => $role->id]), 'tenant-api');
        $url = '/api/tenant/v1/audit-logs';
        $range = ['dateRange' => ['2026-03-01 00:00:00', '2026-03-01 23:59:59.999999']];
        $this->getJson($url.'?'.http_build_query($range))->assertOk();
        foreach ([$url, $url.'/export'] as $endpoint) {
            $this->assertInvalidDates($endpoint);
            $this->getJson($endpoint.'?event=audit.read&tenantId='.$foreign->tenant_id.'&tenant_id='.$foreign->tenant_id)
                ->assertOk()->assertJsonFragment(['description' => $own->description])
                ->assertJsonMissing(['description' => $foreign->description]);
            $this->getJson($endpoint.'?dateRange[]=2026-01-02&dateRange[]=2026-01-01')
                ->assertUnprocessable()->assertJsonValidationErrors('dateRange.1');
        }
        $this->getJson($url.'/'.$foreign->id)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['event' => 'audit-log.exported', 'tenant_id' => $own->tenant_id]);
    }

    public function test_day_ranges_include_the_last_day_and_explicit_times_keep_their_precision(): void
    {
        [$own] = $this->records();
        $own->update(['created_at' => '2026-03-01 12:00:00']);
        $nextDay = AuditLog::query()->create([
            'tenant_id' => $own->tenant_id, 'description' => 'Tomorrow', 'event' => 'audit.read',
            'created_at' => '2026-03-02 00:00:00',
        ]);
        $service = app(AuditLogServiceInterface::class);
        $filters = ['tenantId' => $own->tenant_id, 'event' => 'audit.read', 'dateRange' => ['2026-03-01', '2026-03-01']];
        self::assertSame([$own->id], $service->adminExportIds($filters)->all());
        self::assertSame([$own->id], $service->tenantExportRows($own->tenant_id, $filters)->modelKeys());
        $page = $service->pageForAdmin($filters, 15, 1);
        self::assertSame(1, $page->total());
        self::assertFalse($page->first()->relationLoaded('subject'));
        self::assertFalse($page->first()->relationLoaded('causer'));
        $filters['dateRange'][1] = '2026-03-01 11:59:59.999999';
        self::assertTrue($service->adminExportIds($filters)->isEmpty());
        $filters['dateRange'][1] = '2026-03-02 00:00:00';
        self::assertSame([$nextDay->id, $own->id], $service->adminExportIds($filters)->all());
    }

    private function assertInvalidDates(string $endpoint): void
    {
        foreach ([['bad'], 'tomorrow', '2026-02-31'] as $start) {
            $this->getJson($endpoint.'?'.http_build_query(['dateRange' => [$start, '2026-03-01']]))
                ->assertUnprocessable()->assertJsonValidationErrors('dateRange.0');
        }
    }

    private function records(): array
    {
        return array_map(fn (string $description) => AuditLog::query()->create([
            'tenant_id' => Tenant::factory()->createQuietly(['is_active' => 1])->id,
            'event' => 'audit.read', 'description' => $description,
        ]), ['First store event', 'Second store event']);
    }
}
