<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseWorkflowInterface;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class FeatureReleaseTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/admin/v1/settings/feature-releases/flash-sales.buyer';

    private const QUICK_FILTERS = '/api/admin/v1/settings/feature-releases/storefront.catalog-quick-filters';

    private const REVISION = 'X-Settings-Revision';

    public function test_missing_scope_and_disabled_or_expired_release_deny_even_named_tenants(): void
    {
        $admin = Admin::factory()->withPermissions(['settings.feature-flags.show', 'settings.feature-flags.manage', 'tenants.show'])->create();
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
            ->assertJsonPath('data.configured.reason', 'disabled')->assertJsonPath('data.effective.available', false);
        config(['flashsale.buyer_release_override' => null]);
        $this->putJson(self::BASE, $policy, [self::REVISION => '2'])->assertOk();
        $this->travel(2)->hours();
        $this->postJson(self::BASE.'/preview', ['tenant_id' => $tenant->id])->assertOk()->assertJsonPath('data.effective.reason', 'expired');
    }

    public function test_admin_can_preview_a_stable_bucket_and_restore_a_previous_policy_with_history(): void
    {
        $tenant = Tenant::factory()->create();
        $requester = Admin::factory()->withPermissions([
            'settings.feature-flags.show', 'settings.feature-flags.manage', 'settings.feature-releases.approve', 'tenants.show',
        ])->create();
        $this->actingAs($requester, 'admin-api');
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
        $this->putJson(self::BASE, $this->policy([(int) $tenant->id]), [self::REVISION => '1'])->assertOk();
        $this->getJson(self::BASE.'/history/'.$entry.'/preview')->assertOk()->assertHeader(self::REVISION, '2')
            ->assertJsonPath('data.current_policy.tenant_ids', [$tenant->id])
            ->assertJsonPath('data.historical_policy.tenant_ids', [])
            ->assertJsonPath('data.changes.percentage.new', 100)
            ->assertJsonPath('data.expired', false)
            ->assertJsonPath('data.approval_required', true)
            ->assertJsonPath('data.audience_valid', true);
        $pending = $this->postJson(self::BASE.'/history/'.$entry.'/restore', ['reason' => 'Return to the inherited cohort'], [self::REVISION => '2'])
            ->assertAccepted()->assertJsonPath('data.rollout.status', 'pending_approval')
            ->assertJsonPath('data.tenant_ids', [$tenant->id]);
        $approval = self::BASE.'/rollouts/'.$pending->json('data.rollout.id').'/approve';
        $this->postJson($approval, ['reason' => 'Restoration reviewed'], [self::REVISION => '3'])->assertForbidden();
        $this->actingAs(Admin::factory()->withPermissions(['settings.feature-releases.approve', 'settings.feature-releases.show'])->create(), 'admin-api');
        $this->postJson($approval, ['reason' => 'Restoration reviewed'], [self::REVISION => '3'])
            ->assertOk()->assertJsonPath('data.source', 'legacy_snapshot')->assertJsonPath('data.expires_at', null)
            ->assertJsonPath('data.tenant_ids', [])->assertHeader(self::REVISION, '4');
        $this->getJson(self::BASE.'/history')->assertJsonPath('data.0.reason', 'Restoration reviewed')
            ->assertJsonPath('data.0.before_policy.tenant_ids', [$tenant->id])->assertJsonPath('data.0.after_policy.tenant_ids', []);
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
        $this->postJson(self::BASE.'/preview', ['tenant_id' => 1])->assertForbidden();
        $this->putJson(self::BASE, $this->policy([]), [self::REVISION => '0'])->assertForbidden();

        $this->actingAs(Admin::factory()->withPermissions(['settings.feature-flags.manage'])->create(), 'admin-api');
        $this->putJson(self::BASE, $this->policy([999999]), [self::REVISION => '0'])->assertUnprocessable()->assertJsonValidationErrors('tenant_ids');
        $this->putJson(self::BASE, array_replace($this->policy([]), ['expires_at' => null]), [self::REVISION => '0'])
            ->assertUnprocessable()->assertJsonValidationErrors('expires_at');
    }

    public function test_missing_seeded_policy_and_unregistered_gate_deny_exposure(): void
    {
        $tenant = Tenant::factory()->create();
        $control = app(FeatureReleaseServiceInterface::class);
        config(['flashsale.enabled_tenant_ids' => '*', 'flashsale.buyer_release_override' => 'legacy']);
        FeatureRelease::query()->where('key', FlashSaleRelease::KEY)->delete();

        $this->assertFalse($control->allows((int) $tenant->id));
        $this->assertFalse($control->allowsGate('unregistered.release', (int) $tenant->id));
    }

    public function test_inactive_tenant_cannot_be_a_pilot_but_remains_valid_for_exclusion(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 0]);
        $this->actingAs(Admin::factory()->withPermissions(['settings.feature-releases.manage'])->create(), 'admin-api');
        $this->putJson(self::BASE, $this->policy([(int) $tenant->id]), [self::REVISION => '0'])
            ->assertUnprocessable()->assertJsonValidationErrors('tenant_ids');
        $this->putJson(self::BASE, $this->policy([]) + ['excluded_tenant_ids' => [(int) $tenant->id]], [self::REVISION => '0'])
            ->assertOk()->assertJsonPath('data.excluded_tenant_ids', [$tenant->id]);
    }

    public function test_scheduled_rollout_preserves_dwell_after_worker_delay_and_completes_through_approval(): void
    {
        $this->freezeTime();
        $tenant = Tenant::factory()->create();
        $requester = Admin::factory()->withPermissions(['settings.feature-releases.manage', 'settings.feature-releases.show'])->create();
        $approver = Admin::factory()->withPermissions(['settings.feature-releases.approve', 'settings.feature-releases.show'])->create();
        $pilot = $this->policy([(int) $tenant->id]);
        unset($pilot['reason']);
        $stages = [
            $pilot + ['scheduled_at' => now()->addMinutes(5)->toIso8601String()],
            array_replace($pilot, ['percentage' => 100, 'tenant_ids' => [], 'scheduled_at' => now()->addMinutes(10)->toIso8601String()]),
        ];

        $this->actingAs($requester, 'admin-api');
        $draft = $this->postJson(self::QUICK_FILTERS.'/rollouts', ['reason' => 'Early access ramp', 'stages' => $stages], [self::REVISION => '0'])
            ->assertCreated()->assertJsonPath('data.rollout.status', 'draft');
        $url = self::QUICK_FILTERS.'/rollouts/'.$draft->json('data.rollout.id');
        $this->postJson($url.'/submit', ['reason' => 'Request approval'], [self::REVISION => '1'])
            ->assertOk()->assertJsonPath('data.rollout.status', 'pending_approval');
        $this->postJson($url.'/approve', ['reason' => 'No approval access'], [self::REVISION => '2'])->assertForbidden();
        $this->actingAs($approver, 'admin-api');
        $this->postJson($url.'/approve', ['reason' => 'Approved rollout'], [self::REVISION => '2'])
            ->assertOk()->assertJsonPath('data.rollout.status', 'scheduled');

        $this->travel(20)->minutes();
        $workflow = app(FeatureReleaseWorkflowInterface::class);
        $workflow->advanceDue();
        $workflow->advanceDue();
        $this->getJson(self::QUICK_FILTERS)->assertOk()->assertHeader(self::REVISION, '4')
            ->assertJsonPath('data.percentage', 0)->assertJsonPath('data.tenant_ids', [$tenant->id])
            ->assertJsonPath('data.rollout.stages.1.applied_at', null);
        $this->postJson($url.'/complete', ['reason' => 'Still in dwell'], [self::REVISION => '4'])->assertConflict();
        $this->travel(5)->minutes();
        $workflow->advanceDue();
        $this->postJson($url.'/complete', ['reason' => 'Rollout validated'], [self::REVISION => '5'])
            ->assertOk()->assertJsonPath('data.completed', true)->assertJsonPath('data.expires_at', null)
            ->assertJsonPath('data.rollout.status', 'completed');

        $this->actingAs($requester, 'admin-api');
        $this->postJson($url.'/rollback', ['reason' => 'Restore disabled baseline'], [self::REVISION => '6'])
            ->assertOk()->assertJsonPath('data.completed', false)->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.rollout.status', 'rolled_back');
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
