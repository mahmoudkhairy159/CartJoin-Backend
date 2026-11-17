<?php

declare(strict_types=1);

namespace Modules\User\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CentralCustomerOriginConstraintTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.origin_constraint' => array_merge(config('database.connections.sqlite'), [
            'database' => ':memory:', 'foreign_key_constraints' => true,
        ])]);
        DB::setDefaultConnection('origin_constraint');
        $this->artisan('migrate', ['--database' => 'origin_constraint', '--force' => true])->assertExitCode(0);
        Schema::enableForeignKeyConstraints();
    }

    protected function tearDown(): void
    {
        DB::purge('origin_constraint');
        DB::setDefaultConnection('sqlite');
        parent::tearDown();
    }

    public function test_origin_tenant_deletion_preserves_customer_and_other_store_relationship(): void
    {
        $first = Tenant::withoutEvents(fn () => Tenant::factory()->create());
        $second = Tenant::withoutEvents(fn () => Tenant::factory()->create());
        $customer = User::factory()->create(['tenant_id' => $first->id, 'phone' => null]);
        DB::table('tenant_customers')->insert(['tenant_id' => $second->id, 'user_id' => $customer->id]);
        self::assertSame(1, (int) DB::scalar('PRAGMA foreign_keys'));
        DB::table('tenants')->where('id', $first->id)->delete();
        self::assertDatabaseHas('users', ['id' => $customer->id, 'tenant_id' => null]);
        self::assertDatabaseHas('tenant_customers', ['tenant_id' => $second->id, 'user_id' => $customer->id]);
        self::assertDatabaseMissing('tenant_customers', ['tenant_id' => $first->id, 'user_id' => $customer->id]);
    }
}
