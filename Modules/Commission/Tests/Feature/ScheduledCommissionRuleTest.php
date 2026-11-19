<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Repositories\CommissionRuleRepository;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

class ScheduledCommissionRuleTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/tenant/v1/commission-rules';

    private Tenant $tenant;

    private TenantAdmin $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01T00:00:00Z'));
        $this->tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->finance = TenantAdmin::factory()->forTenant($this->tenant->id)->create(['role_id' => $role->id]);
    }

    public function test_bulk_requires_authentication_and_permission(): void
    {
        $payload = ['rules' => [['type' => 'percentage', 'value' => '10']]];
        $this->postJson(self::BASE.'/bulk', $payload)->assertUnauthorized();
        $viewer = TenantAdmin::factory()->forTenant($this->tenant->id)->create();
        $this->actingAs($viewer, 'tenant-api')->postJson(self::BASE.'/bulk', $payload)->assertForbidden();
        $this->assertDatabaseCount('commission_rules', 0);
    }

    public function test_bulk_schedules_a_successor_and_keeps_the_old_rate_until_the_exact_cutoff(): void
    {
        $old = CommissionRule::factory()->percentage('10')->create(['tenant_id' => $this->tenant->id]);
        $currency = Currency::factory()->create();
        $response = $this->actingAs($this->finance, 'tenant-api')->postJson(self::BASE.'/bulk', [
            'rules' => [
                [
                    'type' => 'percentage',
                    'value' => '12.5',
                    'effective_from' => '2026-12-02T03:00:00+03:00',
                    'effective_until' => '2026-12-10T00:00:00Z',
                    'replaces_rule_id' => $old->id,
                ],
                [
                    'type' => 'percentage',
                    'value' => '4',
                    'fixed_amount' => '2.5',
                    'minimum_amount' => '5',
                    'currency_id' => $currency->id,
                    'effective_from' => '2026-12-02T00:00:00Z',
                    'effective_until' => '2026-12-10T00:00:00Z',
                ],
            ],
        ])->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.tenant_id', $this->tenant->id)
            ->assertJsonPath('data.0.effective_from', '2026-12-02T00:00:00Z')
            ->assertJsonPath('data.0.replaces_rule_id', $old->id)
            ->assertJsonPath('data.0.has_successor', false)
            ->assertJsonPath('data.0.window_status', 'scheduled')
            ->assertJsonPath('data.1.fixed_amount', '2.50')
            ->assertJsonPath('data.1.minimum_amount', '5.00');

        $this->assertSame('2026-12-02T00:00:00Z', $old->fresh()->effective_until->toIso8601ZuluString());
        $this->getJson(self::BASE.'/'.$old->id)->assertOk()->assertJsonPath('data.has_successor', true);
        $this->getJson(self::BASE)->assertOk()->assertJsonFragment(['id' => $old->id, 'has_successor' => true]);
        $repository = $this->app->make(CommissionRuleRepository::class);
        $before = CarbonImmutable::parse('2026-12-01T23:59:59.999Z');
        $boundary = CarbonImmutable::parse('2026-12-02T00:00:00Z');
        $afterEnd = CarbonImmutable::parse('2026-12-10T00:00:00Z');
        $this->assertSame([$old->id], $repository->activeCandidates($this->tenant->id, null, null, null, $currency->id, $before)->modelKeys());
        $this->assertEqualsCanonicalizing($response->json('data.*.id'), $repository
            ->activeCandidates($this->tenant->id, null, null, null, $currency->id, $boundary)->modelKeys());
        $this->assertSame([$response->json('data.0.id')], $repository
            ->activeCandidates($this->tenant->id, null, null, null, null, $boundary)->modelKeys());
        $this->assertTrue($repository->activeCandidates($this->tenant->id, null, null, null, $currency->id, $afterEnd)->isEmpty());
    }

    public function test_conflicting_item_rolls_back_the_entire_batch_including_predecessor_edits(): void
    {
        $old = CommissionRule::factory()->percentage('10')->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($this->finance, 'tenant-api')->postJson(self::BASE.'/bulk', [
            'rules' => [
                ['type' => 'percentage', 'value' => '12', 'effective_from' => '2026-12-05T00:00:00Z', 'replaces_rule_id' => $old->id],
                ['type' => 'percentage', 'value' => '15', 'effective_from' => '2026-12-06T00:00:00Z'],
            ],
        ])->assertUnprocessable()->assertJsonStructure(['errors' => ['rules.1']]);
        $this->assertNull($old->fresh()->effective_until);
        $this->assertDatabaseCount('commission_rules', 1);
    }

    public function test_bulk_cannot_replace_a_rule_owned_by_another_tenant(): void
    {
        $other = Tenant::factory()->create();
        $otherRule = CommissionRule::factory()->percentage('3')->create(['tenant_id' => $other->id]);
        $this->actingAs($this->finance, 'tenant-api')->postJson(self::BASE.'/bulk', [
            'rules' => [
                ['type' => 'percentage', 'value' => '12', 'priority' => 10],
                ['type' => 'percentage', 'value' => '15', 'effective_from' => '2026-12-06T00:00:00Z', 'replaces_rule_id' => $otherRule->id],
            ],
        ])->assertNotFound();
        $this->assertNull($otherRule->fresh()->effective_until);
        $this->assertDatabaseCount('commission_rules', 1);
    }

    public function test_new_monetary_terms_require_a_currency_and_valid_utc_bounds(): void
    {
        $currency = Currency::factory()->create();
        $this->actingAs($this->finance, 'tenant-api');
        $this->postJson(self::BASE.'/bulk', ['rules' => [['type' => 'fixed', 'value' => '10']]])
            ->assertUnprocessable()->assertJsonStructure(['errors' => ['rules.0.currency_id']]);
        $this->postJson(self::BASE, ['type' => 'percentage', 'value' => '5', 'minimum_amount' => '10'])
            ->assertUnprocessable()->assertJsonStructure(['errors' => ['currency_id']]);
        $this->postJson(self::BASE, ['type' => 'fixed', 'value' => '5', 'currency_id' => $currency->id, 'effective_from' => '2026-12-32T00:00:00Z'])
            ->assertUnprocessable()->assertJsonStructure(['errors' => ['effective_from']]);
        $this->postJson(self::BASE, ['type' => 'fixed', 'value' => '5', 'currency_id' => $currency->id, 'effective_from' => '2026-11-01T00:00:00Z'])
            ->assertUnprocessable()->assertJsonStructure(['errors' => ['effective_from']]);
        $this->assertDatabaseCount('commission_rules', 0);
    }

    public function test_started_dated_terms_remain_readable_after_retirement(): void
    {
        $this->actingAs($this->finance, 'tenant-api');
        $ruleId = $this->postJson(self::BASE, [
            'type' => 'percentage',
            'value' => '5',
            'effective_from' => '2026-12-02T00:00:00Z',
        ])->assertCreated()->json('data.id');

        $this->travelTo(CarbonImmutable::parse('2026-12-03T00:00:00Z'));
        $this->putJson(self::BASE.'/'.$ruleId, ['value' => '10'])->assertUnprocessable();
        $this->deleteJson(self::BASE.'/'.$ruleId)->assertConflict();
        $this->postJson(self::BASE.'/'.$ruleId.'/deactivate')
            ->assertOk()
            ->assertJsonPath('data.window_status', 'ended')
            ->assertJsonPath('data.effective_until', '2026-12-03T00:00:00Z');
        $this->postJson(self::BASE.'/'.$ruleId.'/activate')->assertUnprocessable();

        $repository = $this->app->make(CommissionRuleRepository::class);
        $this->assertSame([$ruleId], $repository->activeCandidates($this->tenant->id, null, null, null,
            asOf: CarbonImmutable::parse('2026-12-02T00:00:00Z'))->modelKeys());
        $this->assertTrue($repository->activeCandidates($this->tenant->id, null, null, null)->isEmpty());
    }

    public function test_future_linked_rule_can_change_its_fee_without_moving_the_predecessor_cutoff(): void
    {
        $previous = CommissionRule::factory()->percentage('10')->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($this->finance, 'tenant-api');
        $replacement = $this->postJson(self::BASE, [
            'type' => 'percentage',
            'value' => '15',
            'effective_from' => '2026-12-02T02:00:00+02:00',
            'replaces_rule_id' => $previous->id,
        ])->assertCreated()->json('data.id');

        $this->putJson(self::BASE.'/'.$replacement, [
            'type' => 'percentage',
            'value' => '17.25',
            'priority' => 0,
            'status' => 'active',
            'effective_from' => '2026-12-02T00:00:00Z',
        ])->assertOk()->assertJsonPath('data.value', '17.25');
        $this->putJson(self::BASE.'/'.$replacement, ['effective_from' => '2026-12-03T00:00:00Z'])->assertUnprocessable();
        $this->postJson(self::BASE.'/'.$replacement.'/deactivate')->assertUnprocessable();
        $this->postJson(self::BASE.'/'.$previous->id.'/deactivate')->assertUnprocessable();
        $this->assertSame('2026-12-02T00:00:00Z', $previous->fresh()->effective_until->toIso8601ZuluString());
    }

    public function test_legacy_currencyless_fixed_rules_keep_their_original_update_behavior(): void
    {
        $legacy = CommissionRule::factory()->fixed('5')->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($this->finance, 'tenant-api')
            ->putJson(self::BASE.'/'.$legacy->id, ['value' => '6'])
            ->assertOk()
            ->assertJsonPath('data.value', '6.00')
            ->assertJsonPath('data.currency_id', null);
    }
}
