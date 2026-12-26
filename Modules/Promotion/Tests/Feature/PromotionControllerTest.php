<?php

declare(strict_types=1);

namespace Modules\Promotion\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\PromotionReward;

/**
 * CRUD across the Tenant surface, auth gates, validation,
 * cross-tenant isolation, and activation with overlap validation.
 */
class PromotionControllerTest extends PromotionTestCase
{
    // ─── Tenant CRUD ─────────────────────────────────────────────────────

    public function test_kind_migration_round_trips_custom_wire_names_and_nested_payloads(): void
    {
        $promotion = $this->makePromotion($this->tenantA->id);
        $custom = $promotion->rules()->create([
            'tenant_id' => $this->tenantA->id,
            'condition_type' => 'Product',
            'payload_json' => ['legacy' => ['key' => 'preserved']],
        ]);
        $known = $promotion->rewards()->create([
            'tenant_id' => $this->tenantA->id,
            'reward_type' => 'fixed_off',
            'payload_json' => ['value' => '2.50'],
        ]);
        $migration = require base_path('Modules/Promotion/Database/migrations/2026_11_18_153000_classify_promotion_rules_and_rewards.php');
        $migration->down();
        $this->assertSame(['legacy' => ['key' => 'preserved']], $custom->fresh()->payload_json);
        $migration->up();
        $this->assertSame(255, $custom->fresh()->condition_kind->value);
        $this->assertSame('Product', $custom->fresh()->condition_type);
        $this->assertSame(2, $known->fresh()->reward_kind->value);
        $this->assertSame(['value' => '2.50'], $known->fresh()->payload_json);
    }

    public function test_create_validates_typed_payloads_and_preserves_reward_alias(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $payload = $this->promotionPayload([
            'rules' => [['condition_type' => 'product', 'payload_json' => ['product_ids' => [0]]]],
            'rewards' => [['reward_type' => 'percentage_off', 'payload_json' => ['percent' => '100.10']]],
        ]);
        $this->postJson('/api/tenant/v1/promotions', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rules.0.payload_json', 'rewards.0.payload_json']);

        $payload['rules'][0]['payload_json'] = ['product_ids' => [12, 24]];
        $payload['rewards'][0]['payload_json'] = ['percent' => 15];
        $this->postJson('/api/tenant/v1/promotions', $payload)->assertCreated();
        $this->assertDatabaseHas('promotion_rules', ['condition_kind' => 1, 'condition_type' => 'product']);
        $this->assertDatabaseHas('promotion_rewards', ['reward_kind' => 1, 'reward_type' => 'percentage_off']);
    }

    public function test_rules_and_rewards_save_and_reload_with_their_json_types(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $data = [
            'rules' => [[
                'condition_type' => 'cart_total_above',
                'payload_json' => ['amount' => '1000.00', 'currency' => 'EGP', 'note' => '', 'details' => (object) []],
            ]],
            'rewards' => [[
                'reward_type' => 'fixed',
                'payload_json' => ['amount' => '100.00', 'currency' => ' EGP ', 'tiers' => [12, false, null]],
            ]],
        ];

        $this->postJson('/api/tenant/v1/promotions', $this->promotionPayload($data))->assertCreated();
        $promotionId = $this->getJson('/api/tenant/v1/promotions')->assertOk()->json('data.data.0.id');
        $this->assertNotNull($promotionId);
        $url = '/api/tenant/v1/promotions/'.$promotionId;
        $created = json_decode($this->getJson($url)->assertOk()->getContent(), flags: JSON_THROW_ON_ERROR)->data;
        $this->assertSame('1000.00', $created->rules[0]->payload_json->amount);
        $this->assertSame('', $created->rules[0]->payload_json->note);
        $this->assertInstanceOf(\stdClass::class, $created->rules[0]->payload_json->details);
        $this->assertSame([12, false, null], $created->rewards[0]->payload_json->tiers);
        $this->assertSame('EGP', $created->rewards[0]->payload_json->currency);

        $data['rules'][0]['payload_json']['amount'] = '1200.00';
        $data['rewards'][0]['payload_json']['amount'] = '150.00';
        $data['rewards'][0]['payload_json']['tiers'][] = (object) [];
        $this->putJson($url, $data)->assertOk();
        $reloaded = json_decode($this->getJson($url)->assertOk()->getContent(), flags: JSON_THROW_ON_ERROR)->data;
        $this->assertSame('1200.00', $reloaded->rules[0]->payload_json->amount);
        $this->assertSame('150.00', $reloaded->rewards[0]->payload_json->amount);
        $this->assertSame('EGP', $reloaded->rules[0]->payload_json->currency);
        $this->assertInstanceOf(\stdClass::class, $reloaded->rewards[0]->payload_json->tiers[3]);
    }

    public function test_tenant_can_create_a_promotion_scoped_to_its_own_tenant(): void
    {
        // Guard the guard: the fixture must keep admin ids and tenant ids apart,
        // otherwise stamping the admin's own id as tenant_id would look correct.
        $this->assertNotSame(
            (int) $this->tenantAdminA->getKey(),
            (int) $this->tenantA->id,
            'Fixture must keep tenant-admin ids distinct from tenant ids.',
        );

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload())
            ->assertCreated();

        $this->assertDatabaseHas('promotions', [
            'tenant_id' => $this->tenantA->id,
            'name' => 'Summer Sale',
        ]);

        // ...and specifically not under the admin's own id read as a tenant id.
        $this->assertDatabaseMissing('promotions', [
            'name' => 'Summer Sale',
            'tenant_id' => $this->tenantAdminA->getKey(),
        ]);
    }

    public function test_created_promotion_is_attributed_to_the_acting_tenant_admin(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload())
            ->assertCreated();

        $this->assertDatabaseHas('promotions', [
            'name' => 'Summer Sale',
            'created_by_id' => $this->tenantAdminA->getKey(),
            'created_by_type' => $this->tenantAdminA->getMorphClass(),
        ]);
    }

    public function test_created_promotion_has_nested_rules_and_rewards(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload())
            ->assertCreated();

        // Nested rules + rewards are persisted alongside the promotion.
        $this->assertDatabaseHas('promotion_rules', [
            'condition_type' => 'cart_total_above',
        ]);

        $this->assertDatabaseHas('promotion_rewards', [
            'reward_type' => 'percentage_off',
        ]);
    }

    public function test_created_promotion_defaults_status_to_draft(): void
    {
        $payload = $this->promotionPayload();
        unset($payload['status']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $payload)
            ->assertCreated();

        // The default status (draft = 1) is applied when omitted from the payload.
        $this->assertDatabaseHas('promotions', [
            'tenant_id' => $this->tenantA->id,
            'name' => 'Summer Sale',
            'status' => PromotionStatus::DRAFT->value,
        ]);
    }

    public function test_created_promotion_defaults_is_stackable_to_true(): void
    {
        $payload = $this->promotionPayload();
        unset($payload['is_stackable']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $payload)
            ->assertCreated();

        // is_stackable defaults to 1 (true) when omitted.
        $this->assertDatabaseHas('promotions', [
            'tenant_id' => $this->tenantA->id,
            'name' => 'Summer Sale',
            'is_stackable' => 1,
        ]);
    }

    public function test_tenant_cannot_set_tenant_id_from_the_request_body(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload([
                'tenant_id' => $this->tenantB->id,
            ]))
            ->assertCreated();

        // The body value was ignored; the promotion belongs to the authenticated tenant.
        $this->assertDatabaseHas('promotions', [
            'name' => 'Summer Sale',
            'tenant_id' => $this->tenantA->id,
        ]);
        $this->assertDatabaseMissing('promotions', [
            'name' => 'Summer Sale',
            'tenant_id' => $this->tenantB->id,
        ]);
    }

    public function test_tenant_index_lists_only_its_own_promotions(): void
    {
        $this->makePromotion($this->tenantA->id, ['name' => 'Tenant A Promo']);
        $this->makePromotion($this->tenantB->id, ['name' => 'Tenant B Promo']);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/promotions')
            ->assertOk();

        $names = array_column($response->json('data.data'), 'name');

        $this->assertContains('Tenant A Promo', $names);
        $this->assertNotContains('Tenant B Promo', $names);
    }

    public function test_tenant_show_returns_its_own_promotion(): void
    {
        $promotion = $this->makePromotion($this->tenantA->id, ['name' => 'My Promo']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/promotions/'.$promotion->id)
            ->assertOk()
            ->assertJsonPath('data.id', $promotion->id)
            ->assertJsonPath('data.name', 'My Promo');
    }

    /**
     * Cross-tenant access is 404, never 403, so a tenant cannot learn that a
     * promotion id exists elsewhere (constitution Principle I).
     */
    public function test_cross_tenant_show_returns_404_not_403(): void
    {
        $promotionB = $this->makePromotion($this->tenantB->id, ['name' => 'B Only']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/promotions/'.$promotionB->id)
            ->assertNotFound();
    }

    public function test_cross_tenant_update_returns_404(): void
    {
        $promotionB = $this->makePromotion($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/promotions/'.$promotionB->id, ['name' => 'Hacked'])
            ->assertNotFound();
    }

    public function test_tenant_can_update_its_own_promotion(): void
    {
        $promotion = $this->makePromotion($this->tenantA->id, ['name' => 'Old Name']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/promotions/'.$promotion->id, ['name' => 'New Name'])
            ->assertOk();

        $this->assertSame('New Name', $promotion->refresh()->name);
    }

    public function test_update_syncs_rules_and_rewards(): void
    {
        $promotion = $this->makePromotion($this->tenantA->id);
        $promotion->rules()->create([
            'tenant_id' => $this->tenantA->id,
            'condition_type' => 'cart_total_above',
            'payload_json' => ['threshold' => '50.00'],
        ]);
        $promotion->rewards()->create([
            'tenant_id' => $this->tenantA->id,
            'reward_type' => 'percentage_off',
            'payload_json' => ['value' => '5.00'],
        ]);

        $updatePayload = [
            'name' => 'Updated Promo',
            'rules' => [
                [
                    'condition_type' => 'category_in',
                    'payload_json' => ['categories' => [1, 2]],
                ],
            ],
            'rewards' => [
                [
                    'reward_type' => 'fixed_amount_off',
                    'payload_json' => ['value' => '20.00'],
                ],
            ],
        ];

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/promotions/'.$promotion->id, $updatePayload)
            ->assertOk();

        // Old rules/rewards replaced by new ones.
        $this->assertDatabaseMissing('promotion_rules', [
            'promotion_id' => $promotion->id,
            'condition_type' => 'cart_total_above',
        ]);

        $this->assertDatabaseHas('promotion_rules', [
            'promotion_id' => $promotion->id,
            'condition_type' => 'category_in',
        ]);

        $this->assertDatabaseHas('promotion_rewards', [
            'promotion_id' => $promotion->id,
            'reward_type' => 'fixed_amount_off',
        ]);
    }

    public function test_tenant_can_delete_its_own_promotion(): void
    {
        $promotion = $this->makePromotion($this->tenantA->id);

        $promotion->rules()->create(['tenant_id' => $this->tenantA->id, 'condition_type' => 'test', 'payload_json' => []]);
        $promotion->rewards()->create(['tenant_id' => $this->tenantA->id, 'reward_type' => 'test', 'payload_json' => []]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/promotions/'.$promotion->id)
            ->assertOk();

        $this->assertDatabaseMissing('promotions', ['id' => $promotion->id]);
        $this->assertDatabaseMissing('promotion_rules', ['promotion_id' => $promotion->id]);
        $this->assertDatabaseMissing('promotion_rewards', ['promotion_id' => $promotion->id]);
    }

    public function test_cross_tenant_delete_returns_404(): void
    {
        $promotionB = $this->makePromotion($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/promotions/'.$promotionB->id)
            ->assertNotFound();

        $this->assertDatabaseHas('promotions', ['id' => $promotionB->id]);
    }

    // ─── Auth ──────────────────────────────────────────────────────────────

    public function test_tenant_index_requires_authentication(): void
    {
        $this->getJson('/api/tenant/v1/promotions')->assertUnauthorized();
    }

    public function test_tenant_store_requires_authentication(): void
    {
        $this->postJson('/api/tenant/v1/promotions', $this->promotionPayload())
            ->assertUnauthorized();
    }

    public function test_tenant_show_requires_authentication(): void
    {
        $this->getJson('/api/tenant/v1/promotions/1')->assertUnauthorized();
    }

    public function test_tenant_update_requires_authentication(): void
    {
        $this->putJson('/api/tenant/v1/promotions/1', ['name' => 'X'])->assertUnauthorized();
    }

    public function test_tenant_destroy_requires_authentication(): void
    {
        $this->deleteJson('/api/tenant/v1/promotions/1')->assertUnauthorized();
    }

    public function test_tenant_activate_requires_authentication(): void
    {
        $this->postJson('/api/tenant/v1/promotions/1/activate')->assertUnauthorized();
    }

    // ─── Validation ────────────────────────────────────────────────────────

    public function test_store_rejects_missing_name(): void
    {
        $payload = $this->promotionPayload();
        unset($payload['name']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $payload)
            ->assertStatus(422)
            ->assertJsonStructure(['errors', 'message', 'statusCode']);
    }

    public function test_store_rejects_missing_type(): void
    {
        $payload = $this->promotionPayload();
        unset($payload['type']);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $payload)
            ->assertStatus(422);
    }

    public function test_store_rejects_invalid_status(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload([
                'status' => 999,
            ]))
            ->assertStatus(422);
    }

    public function test_store_rejects_end_date_before_start_date(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload([
                'starts_at' => now()->addDays(10)->toDateTimeString(),
                'ends_at' => now()->toDateTimeString(),
            ]))
            ->assertStatus(422);
    }

    public function test_store_rejects_negative_priority(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload([
                'priority' => -1,
            ]))
            ->assertStatus(422);
    }

    // ─── Activation & Overlap ─────────────────────────────────────────────

    public function test_tenant_can_activate_a_draft_promotion(): void
    {
        $promotion = $this->makePromotion($this->tenantA->id, [
            'status' => PromotionStatus::DRAFT->value,
            'starts_at' => now()->toDateTimeString(),
            'ends_at' => now()->addDays(30)->toDateTimeString(),
            'priority' => 0,
            'is_stackable' => true,
        ]);

        DB::enableQueryLog();
        try {
            $this->actingAs($this->tenantAdminA, 'tenant-api')
                ->postJson('/api/tenant/v1/promotions/'.$promotion->id.'/activate')
                ->assertOk()
                ->assertJsonStructure(['data' => ['rules', 'rewards']])
                ->assertJsonPath('data.status', PromotionStatus::ACTIVE->value);

            $sql = collect(DB::getQueryLog())->pluck('query');
            foreach (['promotion_rules', 'promotion_rewards'] as $table) {
                $this->assertCount(1, $sql->filter(fn (string $query) => str_contains($query, $table)), $table);
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertSame(PromotionStatus::ACTIVE, $promotion->refresh()->status);
    }

    /**
     * Activating a non-draft promotion breaks a business rule, not the server:
     * it must answer 422 with the standard envelope, never a 500.
     */
    public function test_activating_a_non_draft_promotion_returns_422(): void
    {
        $promotion = $this->makePromotion($this->tenantA->id, [
            'status' => PromotionStatus::ACTIVE->value,
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions/'.$promotion->id.'/activate')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('statusCode', 422);
    }

    public function test_cross_tenant_activate_returns_404(): void
    {
        $promotionB = $this->makePromotion($this->tenantB->id, [
            'status' => PromotionStatus::DRAFT->value,
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions/'.$promotionB->id.'/activate')
            ->assertNotFound();

        $this->assertSame(PromotionStatus::DRAFT, $promotionB->refresh()->status);
    }

    /**
     * REQ-046-002 conflicts when *either* side is exclusive — an exclusive
     * draft must not slip past a stackable active sibling in the same window.
     */
    public function test_activation_rejects_when_only_the_activating_promotion_is_exclusive(): void
    {
        $this->makePromotion($this->tenantA->id, [
            'name' => 'Stackable Active',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 3,
            'is_stackable' => true,
            'starts_at' => now()->subDays(5)->toDateTimeString(),
            'ends_at' => now()->addDays(30)->toDateTimeString(),
        ]);

        $draft = $this->makePromotion($this->tenantA->id, [
            'name' => 'Exclusive Draft',
            'status' => PromotionStatus::DRAFT->value,
            'priority' => 3,
            'is_stackable' => false,
            'starts_at' => now()->toDateTimeString(),
            'ends_at' => now()->addDays(15)->toDateTimeString(),
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions/'.$draft->id.'/activate')
            ->assertStatus(422)
            ->assertJsonPath('conflicting_promotion', 'Stackable Active');

        $this->assertSame(PromotionStatus::DRAFT, $draft->refresh()->status);
    }

    /**
     * An always-on active exclusive promotion (null date bounds) overlaps every
     * window, so it must still block activation.
     */
    public function test_activation_rejects_overlap_with_open_ended_active_promotion(): void
    {
        $this->makePromotion($this->tenantA->id, [
            'name' => 'Always On',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 7,
            'is_stackable' => false,
            'starts_at' => null,
            'ends_at' => null,
        ]);

        $draft = $this->makePromotion($this->tenantA->id, [
            'status' => PromotionStatus::DRAFT->value,
            'priority' => 7,
            'is_stackable' => false,
            'starts_at' => now()->toDateTimeString(),
            'ends_at' => now()->addDays(5)->toDateTimeString(),
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions/'.$draft->id.'/activate')
            ->assertStatus(422)
            ->assertJsonPath('conflicting_promotion', 'Always On');
    }

    // ─── Status transitions ───────────────────────────────────────────────

    /**
     * Creating straight into `active` would skip REQ-046-002's overlap check.
     */
    public function test_store_rejects_creating_an_already_active_promotion(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions', $this->promotionPayload([
                'status' => PromotionStatus::ACTIVE->value,
            ]))
            ->assertStatus(422);
    }

    public function test_update_rejects_setting_status_to_active_directly(): void
    {
        $promotion = $this->makePromotion($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/promotions/'.$promotion->id, [
                'status' => PromotionStatus::ACTIVE->value,
            ])
            ->assertStatus(422);

        $this->assertSame(PromotionStatus::DRAFT, $promotion->refresh()->status);
    }

    public function test_update_can_cancel_a_promotion(): void
    {
        $promotion = $this->makePromotion($this->tenantA->id, [
            'status' => PromotionStatus::ACTIVE->value,
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/promotions/'.$promotion->id, [
                'status' => PromotionStatus::CANCELLED->value,
            ])
            ->assertOk();

        $this->assertSame(PromotionStatus::CANCELLED, $promotion->refresh()->status);
    }

    public function test_activation_rejects_overlapping_non_stackable_promotion(): void
    {
        // Create an existing active, non-stackable promotion at priority 1.
        $existing = $this->makePromotion($this->tenantA->id, [
            'name' => 'Existing Promo',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 1,
            'is_stackable' => false,
            'starts_at' => now()->subDays(5)->toDateTimeString(),
            'ends_at' => now()->addDays(30)->toDateTimeString(),
        ]);

        // Try to activate a draft promotion with the same priority and overlapping window.
        $draft = $this->makePromotion($this->tenantA->id, [
            'name' => 'Draft Promo',
            'status' => PromotionStatus::DRAFT->value,
            'priority' => 1,
            'is_stackable' => false,
            'starts_at' => now()->toDateTimeString(),
            'ends_at' => now()->addDays(15)->toDateTimeString(),
        ]);

        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions/'.$draft->id.'/activate')
            ->assertStatus(422);

        $response->assertJsonPath('statusCode', 422);
        $response->assertJsonPath('conflicting_promotion', 'Existing Promo');
        $response->assertJsonStructure(['errors', 'conflicting_promotion', 'message', 'statusCode']);

        // Draft promo remains draft.
        $this->assertSame(PromotionStatus::DRAFT, $draft->refresh()->status);
    }

    public function test_activation_allows_stackable_promotions_at_same_priority(): void
    {
        // Existing active, stackable promotion at priority 1.
        $this->makePromotion($this->tenantA->id, [
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 1,
            'is_stackable' => true,
            'starts_at' => now()->subDays(5)->toDateTimeString(),
            'ends_at' => now()->addDays(30)->toDateTimeString(),
        ]);

        // Draft promotion — stackable, same priority, overlapping window.
        $draft = $this->makePromotion($this->tenantA->id, [
            'status' => PromotionStatus::DRAFT->value,
            'priority' => 1,
            'is_stackable' => true,
            'starts_at' => now()->toDateTimeString(),
            'ends_at' => now()->addDays(15)->toDateTimeString(),
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions/'.$draft->id.'/activate')
            ->assertOk()
            ->assertJsonPath('data.status', PromotionStatus::ACTIVE->value);
    }

    public function test_activation_allows_non_overlapping_promotions_at_same_priority(): void
    {
        // Existing active, non-stackable promotion that ends before the draft starts.
        $this->makePromotion($this->tenantA->id, [
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 1,
            'is_stackable' => false,
            'starts_at' => now()->subDays(30)->toDateTimeString(),
            'ends_at' => now()->subDay()->toDateTimeString(),
        ]);

        // Draft starts tomorrow — no overlap.
        $draft = $this->makePromotion($this->tenantA->id, [
            'status' => PromotionStatus::DRAFT->value,
            'priority' => 1,
            'is_stackable' => false,
            'starts_at' => now()->addDay()->toDateTimeString(),
            'ends_at' => now()->addDays(30)->toDateTimeString(),
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions/'.$draft->id.'/activate')
            ->assertOk()
            ->assertJsonPath('data.status', PromotionStatus::ACTIVE->value);
    }

    public function test_cross_tenant_promotions_do_not_trigger_overlap(): void
    {
        // Active non-stackable promotion on tenant B.
        $this->makePromotion($this->tenantB->id, [
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 1,
            'is_stackable' => false,
            'starts_at' => now()->subDays(5)->toDateTimeString(),
            'ends_at' => now()->addDays(30)->toDateTimeString(),
        ]);

        // Draft on tenant A — same priority, overlapping window, but different tenant.
        $draft = $this->makePromotion($this->tenantA->id, [
            'status' => PromotionStatus::DRAFT->value,
            'priority' => 1,
            'is_stackable' => false,
            'starts_at' => now()->toDateTimeString(),
            'ends_at' => now()->addDays(15)->toDateTimeString(),
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/promotions/'.$draft->id.'/activate')
            ->assertOk()
            ->assertJsonPath('data.status', PromotionStatus::ACTIVE->value);
    }

    public function test_cancelled_reward_write_rolls_back_parent_and_rules(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api');
        PromotionReward::creating(fn () => false);
        $this->postJson('/api/tenant/v1/promotions', $this->promotionPayload())->assertServerError();
        $this->assertDatabaseMissing('promotions', ['tenant_id' => $this->tenantA->id]);
        $this->assertDatabaseMissing('promotion_rules', ['tenant_id' => $this->tenantA->id]);
    }
}
