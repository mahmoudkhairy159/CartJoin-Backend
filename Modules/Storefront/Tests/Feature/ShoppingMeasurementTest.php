<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Contracts\ShoppingFunnelReadInterface;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementServiceInterface;
use Modules\Storefront\App\Models\ShoppingJourney;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ShoppingMeasurementTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/user/v1/storefront/measurement';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-01T10:00:00Z'));
        $this->tenant = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);
    }

    public function test_policy_is_default_off_no_store_scoped_and_never_mints_customer_identity(): void
    {
        $users = DB::table('users')->count();
        $policy = $this->getJson(self::BASE.'/policy')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.enabled', false)->json('data');
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $policy['scope_key']);
        $this->postJson(self::BASE.'/journeys', ['notice_version' => 1])->assertStatus(409)->assertJsonPath('data.code', 'measurement_unavailable');
        self::assertSame($users, DB::table('users')->count());
        self::assertSame(0, DB::table('shopping_journeys')->count());
        $other = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $other->id);
        self::assertNotSame($policy['scope_key'], $this->getJson(self::BASE.'/policy')->json('data.scope_key'));
    }

    public function test_tenant_policy_requires_permission_and_version_is_server_owned(): void
    {
        $path = '/api/tenant/v1/storefront/measurement/policy';
        $this->getJson($path)->assertUnauthorized();
        $operator = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($operator, 'tenant-api')->getJson($path)->assertForbidden();
        $this->enable(true);
        $this->putJson($path, ['enabled' => false, 'expected_version' => 1])->assertStatus(409)->assertJsonPath('data.code', 'measurement_policy_changed');
        $this->putJson($path, ['enabled' => false, 'expected_version' => 2, 'tenant_id' => $this->tenant->id])->assertUnprocessable();
    }

    public function test_capability_is_expiring_hash_only_and_reuse_never_extends_horizon(): void
    {
        $this->enable();
        $grant = $this->grant();
        $token = $grant['token'];
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $row = DB::table('shopping_journeys')->first();
        self::assertSame(hash('sha256', $token), $row->token_hash);
        self::assertFalse(str_contains(json_encode($row), $token));
        $this->travel(1)->hours();
        $reused = $this->withHeader('X-Shopping-Journey', $token)->postJson(self::BASE.'/journeys', ['notice_version' => 2])->assertOk()->json('data');
        self::assertSame($token, $reused['token']);
        self::assertSame($grant['expires_at'], $reused['expires_at']);
        $this->getJson(self::BASE.'/journeys/current')->assertOk()->assertJsonMissingPath('data.token')->assertJsonPath('data.status', 'active');
        $this->travel(24)->hours();
        $this->getJson(self::BASE.'/journeys/current')->assertOk()->assertJsonPath('data.status', 'expired');
    }

    public function test_refused_journey_sequence_does_not_record_a_view_or_consume_its_key(): void
    {
        $this->enable();
        $this->withHeader('X-Shopping-Journey', $this->grant()['token']);
        $path = self::BASE.'/product-views/'.$this->product()->id;
        $event = ['event_id' => (string) Str::uuid()];
        $veto = true;
        ShoppingJourney::updating(static function (ShoppingJourney $journey) use (&$veto): bool {
            return ! $veto || ! $journey->isDirty('next_sequence');
        });
        $this->postJson($path, $event)->assertStatus(202)->assertJsonPath('data.recorded', false);
        $this->assertDatabaseCount('shopping_funnel_events', 0);
        $veto = false;
        $this->postJson($path, $event)->assertStatus(202)->assertJsonPath('data.recorded', true)->assertJsonPath('data.duplicate', false);
        $this->assertDatabaseHas('shopping_funnel_events', ['tenant_id' => $this->tenant->id, 'sequence' => 1]);
    }

    public function test_refused_journey_withdrawal_cannot_report_success(): void
    {
        $this->enable();
        $this->withHeader('X-Shopping-Journey', $this->grant()['token']);
        ShoppingJourney::updating(static fn () => false);
        $this->withoutExceptionHandling();
        try {
            $this->deleteJson(self::BASE.'/journeys/current');
            self::fail('A refused withdrawal must surface the persistence error.');
        } catch (\RuntimeException $error) {
            self::assertSame('ShoppingJourney changes were rejected.', $error->getMessage());
        }
        self::assertNull(DB::table('shopping_journeys')->sole()->revoked_at);
    }

    public function test_only_current_eligible_product_views_are_retained_and_duplicates_are_immutable(): void
    {
        $this->enable();
        $this->withHeader('X-Shopping-Journey', $this->grant()['token']);
        $p = $this->product();
        $key = (string) Str::uuid();
        $this->postJson(self::BASE.'/product-views/'.$p->id, ['event_id' => $key])->assertStatus(202)->assertJsonPath('data.recorded', true)->assertJsonPath('data.duplicate', false);
        $this->postJson(self::BASE.'/product-views/'.$p->id, ['event_id' => $key])->assertStatus(202)->assertJsonPath('data.duplicate', true);
        $other = $this->product();
        $this->postJson(self::BASE.'/product-views/'.$other->id, ['event_id' => $key])->assertStatus(409)->assertJsonPath('data.code', 'event_conflict');
        $p->forceFill(['published_at' => null])->save();
        $this->postJson(self::BASE.'/product-views/'.$p->id, ['event_id' => (string) Str::uuid()])->assertStatus(202)->assertJsonPath('data.recorded', false);
        self::assertSame(1, DB::table('shopping_funnel_events')->count());
        foreach (DB::connection()->getSchemaBuilder()->getColumnListing('shopping_funnel_events') as $column) {
            self::assertDoesNotMatchRegularExpression('/(?:token|ip_address|user_agent|email|phone|url)/', $column);
        }
    }

    public function test_withdrawal_stops_collection_and_does_not_rewrite_earlier_cutoff(): void
    {
        $this->enable();
        $this->withHeader('X-Shopping-Journey', $this->grant()['token']);
        $p = $this->product();
        $this->travel(1)->minutes();
        $this->recordView($p);
        $before = CarbonImmutable::now('UTC')->addSeconds(30);
        $this->travel(1)->minutes();
        $withdrawn = CarbonImmutable::now('UTC');
        $this->deleteJson(self::BASE.'/journeys/current')->assertOk()->assertJsonPath('data.choice', 'off');
        $this->recordView($p, false);
        $reader = $this->reader();
        $old = $reader->chunk($this->tenant->id, null, '2026-11-01', '2026-11-01', $before, 0)[0];
        self::assertNull($old['revoked_at']);
        self::assertSame(1, count($old['events']));
        $now = $reader->chunk($this->tenant->id, null, '2026-11-01', '2026-11-01', $withdrawn->addSecond(), 0)[0];
        self::assertSame($withdrawn->getTimestamp(), CarbonImmutable::parse($now['collection_ends_at'])->getTimestamp());
        self::assertNotNull($now['revoked_at']);
    }

    public function test_policy_toggle_closes_old_journey_permanently_but_preserves_its_history(): void
    {
        $this->enable();
        $token = $this->grant()['token'];
        $this->withHeader('X-Shopping-Journey', $token);
        $p = $this->product();
        $this->travel(1)->minutes();
        $this->recordView($p);
        $before = CarbonImmutable::now('UTC')->addSeconds(10);
        $this->travel(1)->minutes();
        $closed = CarbonImmutable::now('UTC');
        $service = app(ShoppingMeasurementServiceInterface::class);
        $this->context();
        $service->updatePolicy($this->tenant->id, false, 2);
        $service->updatePolicy($this->tenant->id, true, 3);
        $this->recordView($p, false);
        $this->getJson(self::BASE.'/journeys/current')->assertOk()->assertJsonPath('data.status', 'policy_changed');
        $old = $this->reader()->chunk($this->tenant->id, null, '2026-11-01', '2026-11-01', $before, 0)[0];
        self::assertTrue(CarbonImmutable::parse($old['collection_ends_at'])->gt($closed));
        $new = $this->reader()->chunk($this->tenant->id, null, '2026-11-01', '2026-11-01', $closed->addSecond(), 0)[0];
        self::assertSame($closed->getTimestamp(), CarbonImmutable::parse($new['collection_ends_at'])->getTimestamp());
    }

    public function test_wrong_store_token_cannot_collect_or_revoke_original_journey(): void
    {
        $this->enable();
        $token = $this->grant()['token'];
        $other = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $other->id)->withHeader('X-Shopping-Journey', $token);
        $this->getJson(self::BASE.'/journeys/current')->assertOk()->assertJsonPath('data.status', 'missing');
        $this->deleteJson(self::BASE.'/journeys/current')->assertOk();
        self::assertNull(DB::table('shopping_journeys')->first()->revoked_at);
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson(self::BASE.'/journeys/current')->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_authenticated_account_switch_cannot_retarget_existing_capability(): void
    {
        $this->enable();
        $a = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $b = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($a, 'user-api');
        $token = $this->grant()['token'];
        $this->withHeader('X-Shopping-Journey', $token);
        $p = $this->product();
        $this->recordView($p);
        $this->actingAs($b, 'user-api');
        $this->recordView($p, false);
        $this->getJson(self::BASE.'/journeys/current')->assertOk()->assertJsonPath('data.status', 'context_changed');
        self::assertSame(1, DB::table('shopping_funnel_events')->count());
    }

    public function test_later_test_marker_never_reclassifies_an_earlier_historical_snapshot(): void
    {
        $this->enable();
        $this->withHeader('X-Shopping-Journey', $this->grant()['token']);
        $p = $this->product();
        $this->travel(1)->minutes();
        $this->recordView($p);
        $before = CarbonImmutable::now('UTC')->addSeconds(10);
        $this->travel(1)->minutes();
        config(['storefront.measurement_source_is_test' => true]);
        $this->recordView($p);
        config(['storefront.measurement_source_is_test' => false]);
        $old = $this->reader()->chunk($this->tenant->id, null, '2026-11-01', '2026-11-01', $before, 0)[0];
        self::assertFalse($old['is_test']);
        self::assertFalse($old['events'][0]['is_test']);
        $new = $this->reader()->chunk($this->tenant->id, null, '2026-11-01', '2026-11-01', CarbonImmutable::now('UTC')->addSecond(), 0)[0];
        self::assertTrue($new['is_test']);
        self::assertTrue($new['events'][1]['is_test']);
    }

    public function test_event_budget_is_bounded_and_reports_clipped_observation_without_more_rows(): void
    {
        $this->enable();
        $this->withHeader('X-Shopping-Journey', $this->grant()['token']);
        $p = $this->product();
        for ($i = 0; $i < 200; $i++) {
            $this->travel(1)->seconds();
            $this->recordView($p);
        }$this->travel(1)->seconds();
        $this->recordView($p, false);
        self::assertSame(200, DB::table('shopping_funnel_events')->count());
        $row = $this->reader()->chunk($this->tenant->id, null, '2026-11-01', '2026-11-01', CarbonImmutable::now('UTC')->addSecond(), 0)[0];
        self::assertTrue($row['event_limit_reached']);
    }

    public function test_cached_context_cannot_bypass_current_policy_or_withdrawal(): void
    {
        $this->enable();
        $token = $this->grant()['token'];
        $p = $this->product();
        $this->context();
        $request = Request::create('/optional-view', 'POST');
        $request->headers->set('X-Shopping-Journey', $token);
        $factory = app(ShoppingMeasurementRequestContextInterface::class);
        $ctx = $factory->forRequest($request);
        self::assertNotNull($ctx);
        app(ShoppingMeasurementServiceInterface::class)->updatePolicy($this->tenant->id, false, 2);
        $result = app(ShoppingFunnelRecorderInterface::class)->productViewed($ctx, $p->id, (string) Str::uuid());
        self::assertFalse($result['recorded']);
        self::assertSame(0, DB::table('shopping_funnel_events')->count());
    }

    public function test_missing_optional_event_storage_rolls_back_only_measurement_savepoint(): void
    {
        $this->enable();
        $this->withHeader('X-Shopping-Journey', $this->grant()['token']);
        $p = $this->product();
        Schema::rename('shopping_funnel_events', 'shopping_funnel_events_unavailable');
        try {
            $this->recordView($p, false);
            self::assertSame(0, (int) DB::table('shopping_journeys')->first()->next_sequence);
            self::assertSame(0, DB::table('shopping_funnel_events_unavailable')->count());
        } finally {
            Schema::rename('shopping_funnel_events_unavailable', 'shopping_funnel_events');
        }
    }

    public function test_expired_retention_is_not_read_before_bounded_cleanup_and_owned_children_are_removed(): void
    {
        $this->enable();
        $this->withHeader('X-Shopping-Journey', $this->grant()['token']);
        $p = $this->product();
        $this->recordView($p);
        $this->travel(181)->days();
        $reader = $this->reader();
        self::assertSame([], $reader->chunk($this->tenant->id, null, '2026-11-01', '2026-11-01', CarbonImmutable::now('UTC'), 0));
        $coverage = $reader->coverage($this->tenant->id, null, CarbonImmutable::now('UTC'));
        self::assertSame(180, $coverage['retention_days']);
        self::assertTrue(CarbonImmutable::parse($coverage['retained_from'])->gt('2026-11-01'));
        app(TenantContextInterface::class)->central(fn () => app(ShoppingMeasurementServiceInterface::class)->cleanup());
        self::assertSame(0, DB::table('shopping_journeys')->count(), 'Expired journey must be deleted');
        self::assertSame(0, DB::table('shopping_funnel_events')->count(), 'Owned event must cascade');
    }

    public function test_vendor_projection_freezes_observed_seller_and_omits_other_seller_facts(): void
    {
        $this->enable();
        $this->context();
        $a = Vendor::factory()->create();
        $b = Vendor::factory()->create();
        DB::table('tenant_settings')->where('tenant_id', $this->tenant->id)->update(['vendor_marketplace_enabled' => 1]);
        foreach ([$a, $b] as $v) {
            DB::table('tenant_vendors')->insert(['tenant_id' => $this->tenant->id, 'vendor_id' => $v->id, 'status' => 2, 'created_at' => now(), 'updated_at' => now()]);
        }
        $p = $this->product();
        $p->update(['vendor_id' => $a->id]);
        $token = $this->grant()['token'];
        $this->withHeader('X-Shopping-Journey', $token);
        $this->recordView($p);
        $p->update(['vendor_id' => $b->id]);
        $this->recordView($p);
        $asOf = CarbonImmutable::now('UTC')->addSecond();
        $reader = $this->reader();
        $own = $reader->chunk($this->tenant->id, $a->id, '2026-11-01', '2026-11-01', $asOf, 0);
        self::assertCount(1, $own);
        self::assertCount(1, $own[0]['events']);
        self::assertSame([$a->id], $own[0]['events'][0]['vendor_ids']);
        $other = $reader->chunk($this->tenant->id, $b->id, '2026-11-01', '2026-11-01', $asOf, 0);
        self::assertCount(1, $other[0]['events']);
        self::assertSame([$b->id], $other[0]['events'][0]['vendor_ids']);
        DB::table('tenant_vendors')->where(['tenant_id' => $this->tenant->id, 'vendor_id' => $a->id])->update(['status' => 3]);
        try {
            $reader->chunk($this->tenant->id, $a->id, '2026-11-01', '2026-11-01', $asOf, 0);
            self::fail('Revoked workspace must not read facts.');
        } catch (HttpException $error) {
            self::assertSame(404, $error->getStatusCode());
        }
    }

    private function enable(bool $keepStaff = false): void
    {
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $admin = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($admin, 'tenant-api')->putJson('/api/tenant/v1/storefront/measurement/policy', ['enabled' => true, 'expected_version' => 1])->assertOk()->assertJsonPath('data.notice_version', 2);
        if (! $keepStaff) {
            auth('tenant-api')->forgetUser();
            Auth::setDefaultDriver('user-api');
            app(TenantContextInterface::class)->end();
        }
    }

    private function grant(): array
    {
        return $this->postJson(self::BASE.'/journeys', ['notice_version' => 2])->assertStatus(201)->json('data');
    }

    private function product(): Product
    {
        $this->context();
        $p = Product::factory()->create(['tenant_id' => $this->tenant->id, 'status' => ProductStatus::ACTIVE, 'published_at' => now()->subDay()]);
        ProductVariant::factory()->create(['tenant_id' => $this->tenant->id, 'product_id' => $p->id, 'price' => '100.00']);
        self::assertTrue(Product::whereKey($p->id)->published()->exists(), 'Fixture must be eligible before recording');

        return $p;
    }

    private function recordView(Product $product, bool $recorded = true): void
    {
        $this->postJson(self::BASE.'/product-views/'.$product->id, ['event_id' => (string) Str::uuid()])->assertStatus(202)->assertJsonPath('data.recorded', $recorded);
    }

    private function context(): void
    {
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
    }

    private function reader(): ShoppingFunnelReadInterface
    {
        $this->context();

        return app(ShoppingFunnelReadInterface::class);
    }
}
