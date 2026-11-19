<?php

declare(strict_types=1);

namespace Modules\Banner\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class BannerMeasurementTest extends TestCase
{
    use RefreshDatabase;

    private const MEASUREMENT = '/api/user/v1/storefront/measurement';

    private const REPORT = '/api/tenant/v1/reports/banner-performance';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-19T23:59:00Z'));
        $this->tenant = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);
    }

    public function test_recording_requires_current_consent_and_a_public_banner_in_the_current_tenant_and_placement(): void
    {
        $live = $this->banner();
        $this->event($live, 'impression')->assertJsonPath('data.recorded', false);
        $this->allow($this->tenant);
        $this->withHeader('X-Shopping-Journey', 'invalid')->event($live, 'impression')->assertJsonPath('data.recorded', false);
        $this->grant($this->tenant);

        $this->event($this->banner(['ends_at' => now()->subMinute()]), 'impression')->assertJsonPath('data.recorded', false);
        $this->event($this->banner(['starts_at' => now()->addHour()]), 'impression')->assertJsonPath('data.recorded', false);
        $draft = $this->banner();
        $draft->forceFill(['is_published' => 0])->save();
        $this->event($draft, 'impression')->assertJsonPath('data.recorded', false);
        $this->event($this->banner(['tenant_id' => Tenant::factory()->create()->id]), 'impression')->assertJsonPath('data.recorded', false);
        $this->event($live, 'impression', placement: 'homepage_promo')->assertJsonPath('data.recorded', false);
        $this->event($this->banner(['link_url' => null]), 'click')->assertJsonPath('data.recorded', false);
        $this->event($live, 'impression', 'invalid')->assertUnprocessable()->assertJsonValidationErrors('view_id');

        $this->event($live, 'impression')->assertJsonPath('data.recorded', true);
        $this->deleteJson(self::MEASUREMENT.'/journeys/current')->assertOk();
        $this->event($live, 'click')->assertJsonPath('data.recorded', false);
        $this->assertDatabaseCount('shopping_banner_impressions', 1);
        $this->assertDatabaseCount('shopping_funnel_events', 0);
    }

    public function test_ctr_deduplicates_retries_and_attributes_clicks_to_the_impression_day(): void
    {
        $staff = $this->allow($this->tenant);
        $this->grant($this->tenant);
        $hero = $this->banner();
        $promo = $this->banner(['placement' => BannerPlacement::HOMEPAGE_PROMO]);
        $view = (string) Str::uuid();
        $this->event($hero, 'impression', $view)->assertJsonPath('data.recorded', true);
        $this->event($hero, 'impression', $view)->assertJsonPath('data.duplicate', true);
        $this->event($hero, 'impression')->assertJsonPath('data.recorded', true);
        $this->event($promo, 'impression', $view, 'homepage_promo')->assertConflict()->assertJsonPath('data.code', 'event_conflict');

        $this->travel(2)->minutes();
        $this->event($hero, 'click', $view)->assertJsonPath('data.recorded', true);
        $this->event($hero, 'click', $view)->assertJsonPath('data.duplicate', true);
        $fastView = (string) Str::uuid();
        $this->event($promo, 'click', $fastView, 'homepage_promo')->assertJsonPath('data.recorded', true);
        $this->event($promo, 'impression', $fastView, 'homepage_promo')->assertJsonPath('data.duplicate', true);

        $this->actingAs($staff, 'tenant-api')->getJson(self::REPORT.'?from=2026-11-19&to=2026-11-19')
            ->assertOk()->assertJsonPath('data.totals', ['impressions' => 2, 'clicks' => 1, 'ctr' => 0.5])
            ->assertJsonPath('data.banners.items.0.banner_id', $hero->id)
            ->assertJsonPath('data.banners.items.0.title', 'Campaign '.$hero->id)
            ->assertJsonPath('data.placements.0.ctr', 0.5)
            ->assertJsonPath('data.placements.1.ctr', null);

        $this->getJson(self::REPORT.'?from=2026-11-20&to=2026-11-20')
            ->assertOk()->assertJsonPath('data.totals.impressions', 1)->assertJsonPath('data.totals.clicks', 1)
            ->assertJsonPath('data.placements.1.impressions', 1);
    }

    public function test_report_requires_permission_and_excludes_other_tenants_and_test_journeys(): void
    {
        $this->getJson(self::REPORT)->assertUnauthorized();
        $limited = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($limited, 'tenant-api')->getJson(self::REPORT)->assertForbidden();

        $staff = $this->allow($this->tenant);
        $this->grant($this->tenant);
        $this->event($this->banner(), 'impression')->assertJsonPath('data.recorded', true);
        DB::table('shopping_journeys')->where('tenant_id', $this->tenant->id)->update(['is_test' => 1]);

        $other = Tenant::factory()->create();
        $this->allow($other);
        $this->grant($other);
        $this->event($this->banner(['tenant_id' => $other->id]), 'click')->assertJsonPath('data.recorded', true);

        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->actingAs($staff, 'tenant-api')
            ->getJson(self::REPORT)->assertOk()->assertJsonPath('data.totals.impressions', 0)->assertJsonPath('data.banners.items', []);
        $this->getJson(self::REPORT.'?tenant_id='.$other->id)->assertUnprocessable();
        $this->getJson(self::REPORT.'?from=2025-09-01&to=2026-11-19')->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_notice_change_requires_fresh_consent_and_old_journeys_cannot_submit_banner_events(): void
    {
        $this->allow($this->tenant);
        $this->grant($this->tenant);
        $banner = $this->banner();
        DB::table('shopping_journeys')->where('tenant_id', $this->tenant->id)->update(['banner_measurement_allowed' => 0]);
        $this->event($banner, 'impression')->assertJsonPath('data.recorded', false);

        $migration = require base_path('Modules/Storefront/Database/migrations/2026_11_19_182000_rotate_shopping_measurement_notice_for_banners.php');
        $migration->up();
        $this->getJson(self::MEASUREMENT.'/policy')->assertOk()->assertJsonPath('data.notice_version', 3);
        $this->postJson(self::MEASUREMENT.'/journeys', ['notice_version' => 2])->assertConflict();
        $this->event($banner, 'impression')->assertJsonPath('data.recorded', false);

        $this->grant($this->tenant, 3);
        $this->event($banner, 'impression')->assertJsonPath('data.recorded', true);
        $migration->down();
        $this->getJson(self::MEASUREMENT.'/policy')->assertOk()->assertJsonPath('data.notice_version', 4);
    }

    private function banner(array $overrides = []): Banner
    {
        $banner = Banner::create($overrides + [
            'tenant_id' => $this->tenant->id,
            'placement' => BannerPlacement::HOMEPAGE_HERO,
            'link_url' => '/shop',
            'is_active' => 1,
        ]);
        $banner->translations()->create(['locale' => 'en', 'title' => 'Campaign '.$banner->id, 'slug' => 'campaign-'.$banner->id]);

        return $banner;
    }

    private function allow(Tenant $tenant): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id)->actingAs($staff, 'tenant-api')
            ->putJson('/api/tenant/v1/storefront/measurement/policy', ['enabled' => true, 'expected_version' => 1])->assertOk();
        Auth::guard('tenant-api')->forgetUser();
        Auth::setDefaultDriver('user-api');
        app(TenantContextInterface::class)->end();

        return $staff;
    }

    private function grant(Tenant $tenant, int $version = 2): void
    {
        $token = $this->withHeader('X-Tenant-ID', (string) $tenant->id)->withHeader('X-Shopping-Journey', '')
            ->postJson(self::MEASUREMENT.'/journeys', ['notice_version' => $version])->assertCreated()->json('data.token');
        $this->withHeader('X-Shopping-Journey', $token);
    }

    private function event(Banner $banner, string $event, ?string $view = null, string $placement = 'homepage_hero'): TestResponse
    {
        $response = $this->postJson(self::MEASUREMENT.'/banner-events/'.$banner->id, [
            'view_id' => $view ?? (string) Str::uuid(),
            'placement' => $placement,
            'event' => $event,
        ]);

        if ($response->status() < 400) {
            $response->assertAccepted()->assertHeader('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
