<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Tests\TestCase;

final class ReportQueryValidationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/admin/v1/reports/';

    public function test_snapshot_reads_and_follow_up_requests_require_a_valid_query_scope(): void
    {
        $this->getJson(self::BASE.'customer-cohorts?tenantId[]=1')->assertUnauthorized();
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api');
        $id = Str::uuid();
        foreach (['customer-cohorts', 'merchant-lifecycle', 'shopping-funnel', 'order-operations'] as $type) {
            $base = self::BASE.$type;
            $this->getJson($base.'?tenantId[]=1')->assertUnprocessable()->assertJsonValidationErrors('tenantId');
            $this->getJson($base.'/generations/'.$id.'?tenantId[]=1')->assertUnprocessable()->assertJsonValidationErrors('tenantId');
            $this->getJson($base.'/generations/'.$id.'?tenantId=2')->assertNotFound();
            if ($type !== 'customer-cohorts') {
                $this->getJson($base.'/exports/'.$id.'?tenantId=0')->assertUnprocessable()->assertJsonValidationErrors('tenantId');
                $this->getJson($base.'/exports/'.$id.'/download?tenantId[]=1')->assertUnprocessable()->assertJsonValidationErrors('tenantId');
            }
        }
    }

    public function test_cohort_generation_cannot_fall_back_to_global_when_given_a_body_selector(): void
    {
        Queue::fake();
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api');
        $this->postJson(self::BASE.'customer-cohorts/generate', ['tenantId' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('tenantId');
        Queue::assertNothingPushed();
    }

    public function test_export_operations_accept_only_supported_status_and_valid_pagination(): void
    {
        $url = self::BASE.'export-operations';
        $this->getJson($url.'?status[]=bad')->assertUnauthorized();
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api');
        $this->getJson($url.'?status[]=bad&cursor[]=bad')
            ->assertUnprocessable()->assertJsonValidationErrors(['status', 'cursor']);
        $this->getJson($url.'?cursor=e30')->assertUnprocessable()->assertJsonValidationErrors('cursor');
        $cursor = (new Cursor(['id' => 5], true))->encode();
        $this->getJson($url.'?status=ready&cursor='.$cursor)->assertOk()->assertJsonCount(0, 'data.data');
    }
}
