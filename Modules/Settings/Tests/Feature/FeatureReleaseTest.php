<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class FeatureReleaseTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/admin/v1/settings/feature-releases/flash-sales.buyer';

    private const REVISION = 'X-Settings-Revision';

    public function test_missing_scope_and_disabled_or_expired_release_deny_even_named_tenants(): void
    {
        $admin = Admin::factory()->withPermissions(['settings.feature-flags.show', 'settings.feature-flags.manage'])->create();
        $tenant = Tenant::factory()->create();
        $control = app(FeatureReleaseServiceInterface::class);
        $this->assertFalse($control->allows(null));
        $this->assertFalse($control->allows(999999));

        $this->actingAs($admin, 'admin-api');
        $policy = $this->policy([(int) $tenant->id]);
        $this->putJson(self::BASE, $policy, [self::REVISION => '0'])->assertOk()->assertHeader(self::REVISION, '1');
        $this->assertTrue($control->allows((int) $tenant->id));
        config(['flashsale.buyer_release_override' => 'off']);
        $this->postJson(self::BASE.'/preview', ['tenant_id' => $tenant->id])->assertOk()
            ->assertJsonPath('data.configured.reason', 'named_tenant')
            ->assertJsonPath('data.effective.reason', 'deployment_off');

        config(['flashsale.buyer_release_override' => null, 'flashsale.enabled_tenant_ids' => '*']);
        $this->putJson(self::BASE, array_replace($policy, ['enabled' => false]), [self::REVISION => '1'])->assertOk();
        $this->assertFalse($control->allows((int) $tenant->id));
        config(['flashsale.buyer_release_override' => 'legacy']);
        $this->postJson(self::BASE.'/preview', ['tenant_id' => $tenant->id])->assertOk()
            ->assertJsonPath('data.configured.reason', 'disabled')->assertJsonPath('data.effective.available', true);
        config(['flashsale.buyer_release_override' => null]);
        $this->putJson(self::BASE, $policy, [self::REVISION => '2'])->assertOk();
        $this->travel(2)->hours();
        $this->postJson(self::BASE.'/preview', ['tenant_id' => $tenant->id])->assertOk()->assertJsonPath('data.effective.reason', 'expired');
    }

    public function test_admin_can_preview_a_stable_bucket_and_restore_a_previous_policy_with_history(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingAs(Admin::factory()->withPermissions(['settings.feature-flags.show', 'settings.feature-flags.manage'])->create(), 'admin-api');
        $view = $this->getJson(self::BASE)->assertOk()->assertHeader(self::REVISION, '0')->assertJsonPath('data.source', 'legacy_snapshot');
        $this->assertNotEmpty($view->json('data.label'));

        $candidate = $this->policy([]);
        unset($candidate['reason']);
        $preview = $this->postJson(self::BASE.'/preview', ['tenant_id' => $tenant->id, 'candidate' => $candidate])->assertOk();
        $bucket = $preview->json('data.configured.bucket');
        $preview->assertJsonPath('data.configured.available', false);
        $candidate['percentage'] = $bucket + 1;
        $this->postJson(self::BASE.'/preview', ['tenant_id' => $tenant->id, 'candidate' => $candidate])->assertOk()
            ->assertJsonPath('data.configured.available', true)->assertJsonPath('data.configured.bucket', $bucket);
        $this->getJson(self::BASE)->assertHeader(self::REVISION, '0');

        $this->putJson(self::BASE, $this->policy([]), [self::REVISION => '0'])->assertOk();
        $this->putJson(self::BASE, $this->policy([]), [self::REVISION => '0'])->assertConflict()->assertHeader(self::REVISION, '1');
        $entry = $this->getJson(self::BASE.'/history')->assertOk()->assertJsonPath('data.0.reason', 'Pilot rollout')->json('data.0.id');
        $this->postJson(self::BASE.'/history/'.$entry.'/restore', ['reason' => 'Return to the inherited cohort'], [self::REVISION => '1'])
            ->assertOk()->assertJsonPath('data.source', 'legacy_snapshot')->assertJsonPath('data.expires_at', null)
            ->assertHeader(self::REVISION, '2');
        $this->getJson(self::BASE.'/history')->assertJsonPath('data.0.reason', 'Return to the inherited cohort');
    }

    public function test_legacy_snapshot_preserves_exact_eligibility_and_writes_require_an_eligible_operator(): void
    {
        config(['flashsale.enabled_tenant_ids' => ' 1 , 1, 02, +3, 4.0, *, 5, 9999999999999999999999999, 0 ']);
        $this->assertSame([1, 5], FlashSaleRelease::legacySnapshot()['tenant_ids']);
        $this->assertSame(0, FlashSaleRelease::legacySnapshot()['percentage']);
        config(['flashsale.enabled_tenant_ids' => ' * ']);
        $this->assertSame(100, FlashSaleRelease::legacySnapshot()['percentage']);

        $this->getJson(self::BASE)->assertUnauthorized();
        $this->actingAs(Admin::factory()->withPermissions(['settings.feature-flags.show'])->create(), 'admin-api')
            ->getJson(self::BASE)->assertOk();
        $this->putJson(self::BASE, $this->policy([]), [self::REVISION => '0'])->assertForbidden();

        $this->actingAs(Admin::factory()->withPermissions(['settings.feature-flags.manage'])->create(), 'admin-api');
        $this->putJson(self::BASE, $this->policy([999999]), [self::REVISION => '0'])->assertUnprocessable()->assertJsonValidationErrors('tenant_ids');
        $this->putJson(self::BASE, array_replace($this->policy([]), ['expires_at' => null]), [self::REVISION => '0'])
            ->assertUnprocessable()->assertJsonValidationErrors('expires_at');
    }

    private function policy(array $tenantIds): array
    {
        return [
            'enabled' => true,
            'percentage' => 0,
            'tenant_ids' => $tenantIds,
            'owner' => 'Release operator',
            'expires_at' => now()->addHour()->toIso8601String(),
            'reason' => 'Pilot rollout',
        ];
    }
}
