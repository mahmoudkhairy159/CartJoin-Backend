<?php

declare(strict_types=1);

namespace Modules\User\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Contracts\CustomerIdentityAuditServiceInterface;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Modules\User\App\Exports\UsersExport;
use Modules\User\App\Jobs\ImportTenantUsersJob;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CustomerIdentityFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    public function test_customer_signup_tenant_cannot_be_changed_by_a_profile_write(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $other = Tenant::factory()->create();
        try {
            $customer->update(['tenant_id' => $other->id]);
            self::fail('Signup attribution was changed.');
        } catch (\DomainException) {
            self::assertNotSame($other->id, $customer->fresh()->tenant_id);
        }
    }

    public function test_ordinary_profile_edits_preserve_signup_origin(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $origin = $customer->tenant_id;
        $customer->update(['name' => 'New display name']);
        self::assertSame($origin, $customer->fresh()->tenant_id);
    }

    public function test_relationship_uses_current_store_and_is_idempotent_without_changing_origin(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $origin = $customer->tenant_id;
        $store = Tenant::factory()->create();
        $this->enter($store);
        $service = app(TenantCustomerServiceInterface::class);
        $first = $service->ensureRelationship($customer);
        $again = $service->ensureRelationship($customer);
        self::assertSame($first->id, $again->id);
        self::assertSame((int) $store->id, (int) $first->tenant_id);
        self::assertSame(1, TenantCustomer::query()->where('tenant_id', $store->id)->count());
        self::assertSame($origin, DB::table('users')->where('id', $customer->id)->value('tenant_id'));
    }

    public function test_missing_context_cannot_create_a_relationship(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $this->expectException(TenantNotResolvable::class);
        app(TenantCustomerServiceInterface::class)->ensureRelationship($customer);
    }

    public function test_local_block_is_preserved_and_does_not_block_other_stores(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $firstStore = Tenant::factory()->create();
        $secondStore = Tenant::factory()->create();
        $this->enter($firstStore);
        $service = app(TenantCustomerServiceInterface::class);
        $relationship = $service->ensureRelationship($customer);
        $relationship->update(['blocked' => 1]);
        try {
            $service->ensureRelationship($customer);
            self::fail('Local block was bypassed.');
        } catch (TenantNotResolvable) {
            self::assertSame(1, $relationship->fresh()->blocked);
        }
        $this->enter($secondStore);
        self::assertSame(0, $service->ensureRelationship($customer)->blocked);
        self::assertSame(0, (int) $customer->blocked);
    }

    public function test_inactive_relationship_is_not_reactivated_by_a_repeat_login(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $this->enter(Tenant::factory()->create());
        $service = app(TenantCustomerServiceInterface::class);
        $relationship = $service->ensureRelationship($customer);
        $relationship->update(['is_active' => 0]);
        $this->expectException(TenantNotResolvable::class);
        $service->ensureRelationship($customer);
    }

    public function test_other_store_relationship_is_hidden_even_without_repository_filter(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $this->enter(Tenant::factory()->create());
        $relationship = app(TenantCustomerServiceInterface::class)->ensureRelationship($customer);
        $this->enter(Tenant::factory()->create());
        self::assertNull(TenantCustomer::query()->find($relationship->id));
    }

    public function test_database_prevents_duplicate_store_customer_pairs(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $store = Tenant::factory()->create();
        $this->enter($store);
        app(TenantCustomerServiceInterface::class)->ensureRelationship($customer);
        $this->expectException(QueryException::class);
        DB::table('tenant_customers')->insert(['tenant_id' => $store->id, 'user_id' => $customer->id]);
    }

    public function test_guest_or_globally_blocked_customer_cannot_acquire_membership(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $customer->update(['is_guest' => 1]);
        $this->enter(Tenant::factory()->create());
        $this->expectException(TenantNotResolvable::class);
        app(TenantCustomerServiceInterface::class)->ensureRelationship($customer);
    }

    public function test_clean_identity_report_is_not_cutover_approval_and_contains_no_secrets(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $report = app(CustomerIdentityAuditServiceInterface::class)->audit();
        self::assertTrue($report['identity_data_ready']);
        self::assertFalse($report['authorization_cutover_ready']);
        self::assertSame(0, $report['summary']['collision_groups']);
        $json = json_encode($report, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($customer->email, $json);
        self::assertStringNotContainsString($customer->password, $json);
        self::assertStringNotContainsString('Sup3rSecret', $json);
    }

    public function test_audit_finds_cross_store_collisions_without_merging_or_changing_rows(): void
    {
        $this->customer(Tenant::factory()->create(), 'same');
        $this->customer(Tenant::factory()->create(), 'same');
        $before = DB::table('users')->orderBy('id')->get()->toJson();
        $report = app(CustomerIdentityAuditServiceInterface::class)->audit();
        self::assertFalse($report['identity_data_ready']);
        self::assertSame(2, $report['summary']['collision_groups']);
        self::assertSame(2, $report['summary']['cross_tenant_collision_groups']);
        self::assertSame($before, DB::table('users')->orderBy('id')->get()->toJson());
    }

    public function test_cross_field_email_username_collision_is_detected(): void
    {
        $first = $this->customer(Tenant::factory()->create(), 'first');
        $second = $this->customer(Tenant::factory()->create(), 'second');
        DB::table('users')->where('id', $second->id)->update(['username' => strtoupper($first->email)]);
        $report = app(CustomerIdentityAuditServiceInterface::class)->audit();
        self::assertSame(1, $report['summary']['collision_groups']);
    }

    public function test_audit_includes_inactive_and_deleted_accounts_even_in_a_store_context(): void
    {
        $first = $this->customer(Tenant::factory()->create(), 'same');
        $second = $this->customer(Tenant::factory()->create(), 'same');
        $second->update(['is_active' => 0, 'deleted_by_user_at' => now()]);
        $this->enter($first->tenant);
        $report = app(CustomerIdentityAuditServiceInterface::class)->audit();
        self::assertSame(2, $report['summary']['customer_accounts']);
        self::assertSame(2, $report['summary']['collision_groups']);
    }

    public function test_repeated_fields_on_one_account_are_not_a_collision(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $customer->update(['username' => $customer->email]);
        self::assertSame(0, app(CustomerIdentityAuditServiceInterface::class)->audit()['summary']['collision_groups']);
    }

    public function test_legacy_phone_normalization_is_a_blocker_and_guest_contacts_are_excluded(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        DB::table('users')->where('id', $customer->id)->update(['phone' => '+20 101 234 5678', 'normalized_phone' => null]);
        $this->customer(Tenant::factory()->create(), 'guest')->update(['is_guest' => 1]);
        $report = app(CustomerIdentityAuditServiceInterface::class)->audit();
        self::assertFalse($report['identity_data_ready']);
        self::assertSame(1, $report['summary']['phone_rows_requiring_normalization']);
        self::assertSame(1, $report['summary']['guest_records_excluded']);
    }

    public function test_command_emits_json_and_returns_failure_for_collision(): void
    {
        $this->customer(Tenant::factory()->create(), 'same');
        $this->customer(Tenant::factory()->create(), 'same');
        self::assertSame(1, Artisan::call('users:audit-central-identity', ['--json' => true]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($report['read_only']);
        self::assertFalse($report['identity_data_ready']);
    }

    public function test_empty_audit_has_no_false_collisions(): void
    {
        self::assertSame(0, Artisan::call('users:audit-central-identity', ['--json' => true]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(0, $report['summary']['customer_accounts']);
        self::assertSame(0, $report['summary']['collision_groups']);
    }

    public function test_relationship_migration_can_be_reversed(): void
    {
        $migration = require base_path('Modules/User/Database/migrations/2026_11_17_210000_create_tenant_customers_table.php');
        $migration->down();
        self::assertFalse(Schema::hasTable('tenant_customers'));
        $migration->up();
        self::assertTrue(Schema::hasTable('tenant_customers'));
    }

    public function test_admin_reassignment_returns_422_without_mutating_customer(): void
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);
        $admin = Admin::factory()->create(['role_id' => $role->id]);
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $origin = $customer->tenant_id;
        $other = Tenant::factory()->create();
        $this->actingAs($admin, 'admin-api')->putJson('/api/admin/v1/users/'.$customer->id, [
            'tenant_id' => $other->id,
            'phone' => '+201012345678',
            'is_active' => 1,
            'blocked' => 0,
        ])->assertUnprocessable()->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors('tenant_id');
        self::assertSame($origin, $customer->fresh()->tenant_id);
    }

    public function test_global_block_and_deletion_cannot_create_relationships(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'owner');
        $customer->update(['blocked' => 1]);
        $this->enter(Tenant::factory()->create());
        try {
            app(TenantCustomerServiceInterface::class)->ensureRelationship($customer);
            self::fail('Global block was bypassed.');
        } catch (TenantNotResolvable) {
            self::assertSame(0, TenantCustomer::query()->count());
        }
        $customer->blocked = 0;
        $customer->deleted_by_user_at = now();
        $this->expectException(TenantNotResolvable::class);
        app(TenantCustomerServiceInterface::class)->ensureRelationship($customer);
    }

    public function test_database_failure_is_reported_without_sql_or_sensitive_details(): void
    {
        $this->mock(CustomerIdentityAuditServiceInterface::class, function ($mock): void {
            $mock->shouldReceive('audit')->once()->andThrow(new QueryException(
                'mysql', 'select secret_email from users', [], new \PDOException('private-connection-detail')
            ));
        });
        self::assertSame(2, Artisan::call('users:audit-central-identity', ['--json' => true]));
        $output = Artisan::output();
        $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        self::assertFalse($report['audit_completed']);
        self::assertFalse($report['identity_data_ready']);
        self::assertFalse($report['authorization_cutover_ready']);
        self::assertStringNotContainsString('secret_email', $output);
        self::assertStringNotContainsString('private-connection-detail', $output);
    }

    public function test_export_filters_and_rows_use_store_relationship_state_in_central_jobs(): void
    {
        $customer = $this->customer(Tenant::factory()->create(), 'export_buyer');
        $store = Tenant::factory()->create();
        $this->enter($store);
        app(TenantCustomerServiceInterface::class)->ensureRelationship($customer)->update(['blocked' => 1]);
        app(TenantContextInterface::class)->end();
        $export = new UsersExport(['customerTenantId' => $store->id, 'blocked' => 1], 1000);
        $rows = $export->query()->get();
        self::assertSame([$customer->id], $rows->pluck('id')->all());
        $mapped = $export->map($rows->first());
        self::assertSame('Yes', $mapped[6]);
        self::assertSame('N/A', $mapped[9]);
        self::assertSame(0, (int) $customer->fresh()->blocked);
    }

    public function test_pre_cutover_tenant_import_job_cannot_mutate_global_identities(): void
    {
        $store = Tenant::factory()->create();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Tenant jobs cannot modify global customer credentials');
        (new ImportTenantUsersJob('unused.csv', 100, null, (int) $store->id))->handle();
    }

    public function test_tenant_customer_counts_use_relationships_instead_of_signup_origin(): void
    {
        $origin = Tenant::factory()->create();
        $store = Tenant::factory()->create();
        $customer = $this->customer($origin, 'related_buyer');
        $this->enter($store);
        app(TenantCustomerServiceInterface::class)->ensureRelationship($customer);
        app(TenantContextInterface::class)->end();
        self::assertSame(1, $origin->users()->count());
        self::assertSame(1, $store->users()->count());
        self::assertSame(0, $store->signupCustomers()->count());
        self::assertSame(1, $origin->signupCustomers()->count());
    }

    private function customer(Tenant $tenant, string $identity): User
    {
        // Deliberately recreate a pre-cutover legacy collision for the read-only auditor.
        if ($identity === 'same' && DB::table('users')->where('username', 'same')->exists()) {
            Schema::table('users', function ($table): void {
                $table->dropUnique('users_global_username_unique');
                $table->dropUnique('users_global_email_unique');
            });
            $row = (array) DB::table('users')->where('username', 'same')->first();
            unset($row['id']);
            $row['tenant_id'] = $tenant->id;
            $id = DB::table('users')->insertGetId($row);

            return User::withoutGlobalScopes()->findOrFail($id);
        }

        return User::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Customer '.$identity,
            'username' => $identity,
            'email' => $identity.'@example.test',
            'phone' => null,
            'normalized_phone' => null,
        ]);
    }

    private function enter(Tenant $tenant): void
    {
        app(TenantContextInterface::class)->initialize($tenant, Surface::CONSOLE, Origin::UNIT_OF_WORK);
    }
}
