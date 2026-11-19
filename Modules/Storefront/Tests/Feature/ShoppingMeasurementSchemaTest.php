<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class ShoppingMeasurementSchemaTest extends TestCase
{
    use RefreshDatabase {beginDatabaseTransaction as private beginOriginalDatabaseTransaction; }

    public function beginDatabaseTransaction(): void
    {
        self::assertSame('sqlite', DB::connection()->getDriverName());
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->beginOriginalDatabaseTransaction();
        $this->beforeApplicationDestroyed(fn () => $pdo->exec('PRAGMA foreign_keys = OFF'));
    }

    public function test_cross_store_event_reference_is_rejected_by_actual_composite_foreign_key(): void
    {
        [$a,$b,$journey] = $this->fixture();
        $this->expectException(QueryException::class);
        DB::table('shopping_funnel_events')->insert($this->event($b->id, $journey));
    }

    public function test_cross_store_binding_reference_is_rejected_by_actual_composite_foreign_key(): void
    {
        [$a,$b,$journey] = $this->fixture();
        $this->expectException(QueryException::class);
        DB::table('shopping_journey_bindings')->insert(['tenant_id' => $b->id, 'journey_id' => $journey, 'actor_kind' => 2, 'actor_hash' => str_repeat('a', 64), 'observed_at' => now()]);
    }

    public function test_sequence_and_dedupe_keys_are_unique_within_a_journey(): void
    {
        [$a,$b,$journey] = $this->fixture();
        $event = $this->event($a->id, $journey);
        DB::table('shopping_funnel_events')->insert($event);
        $event['sequence'] = 2;
        $this->expectException(QueryException::class);
        DB::table('shopping_funnel_events')->insert($event);
    }

    public function test_explicit_owner_event_and_binding_are_accepted_and_journey_removal_cascades(): void
    {
        [$a,$b,$journey] = $this->fixture();
        DB::table('shopping_funnel_events')->insert($this->event($a->id, $journey));
        DB::table('shopping_journey_bindings')->insert(['tenant_id' => $a->id, 'journey_id' => $journey, 'actor_kind' => 2, 'actor_hash' => str_repeat('a', 64), 'observed_at' => now()]);
        self::assertSame(1, DB::table('shopping_funnel_events')->count());
        DB::table('shopping_journeys')->where('id', $journey)->delete();
        self::assertSame(0, DB::table('shopping_funnel_events')->count());
        self::assertSame(0, DB::table('shopping_journey_bindings')->count());
    }

    public function test_working_down_up_does_not_change_existing_tenant_rows_or_invent_observations(): void
    {
        [$a] = $this->fixture();
        $before = (array) DB::table('tenants')->where('id', $a->id)->first();
        $migration = require base_path('Modules/Storefront/Database/migrations/2026_11_19_070000_create_shopping_measurement_facts.php');
        $migration->down();
        $migration->up();
        self::assertSame($before, (array) DB::table('tenants')->where('id', $a->id)->first());
        self::assertSame(0, DB::table('shopping_journeys')->count());
        self::assertSame(0, DB::table('shopping_funnel_events')->count());
    }

    private function fixture(): array
    {
        self::assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $j = DB::table('shopping_journeys')->insertGetId(['tenant_id' => $a->id, 'token_hash' => hash('sha256', 'schema-only'), 'policy_version' => 1, 'actor_kind' => 1, 'admitted_at' => now(), 'expires_at' => now()->addDay(), 'observed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        return [$a, $b, $j];
    }

    private function event(int $tenant, int $journey): array
    {
        return ['tenant_id' => $tenant, 'journey_id' => $journey, 'kind' => 1, 'sequence' => 1, 'key_hash' => str_repeat('a', 64), 'payload_hash' => str_repeat('b', 64), 'vendor_ids' => '[null]', 'child_orders' => '[]', 'occurred_at' => now(), 'observed_at' => now()];
    }
}
