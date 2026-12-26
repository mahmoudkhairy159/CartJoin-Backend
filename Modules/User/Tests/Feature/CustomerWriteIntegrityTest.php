<?php

declare(strict_types=1);

namespace Modules\User\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Contracts\TenantCustomerRepositoryInterface;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CustomerWriteIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_photo_preserves_previous_file_and_compensates_uploaded_copy(): void
    {
        Queue::fake();
        $files = Storage::fake('s3');
        $files->put('users/original.jpg', 'original');
        $customer = User::factory()->create(['image' => 'users/original.jpg']);
        $image = UploadedFile::fake()->image('replacement.jpg');
        request()->files->set('image', $image);
        $this->rejectUpdates(User::class, function () use ($customer, $image): void {
            app(UserServiceInterface::class)->updateUserImage($customer->id, ['image' => $image]);
        });
        self::assertSame('users/original.jpg', $customer->fresh()->image);
        self::assertSame(['users/original.jpg'], $files->allFiles('users'));
    }

    public function test_replacing_a_profile_photo_only_retires_the_previous_file_after_the_outer_commit(): void
    {
        Queue::fake();
        $files = Storage::fake('s3');
        $files->put('users/previous.jpg', 'previous');
        $customer = User::factory()->create(['image' => 'users/previous.jpg']);
        $image = UploadedFile::fake()->image('new.jpg');
        request()->files->set('image', $image);
        $service = app(UserServiceInterface::class);
        DB::beginTransaction();
        try {
            $service->updateUserImage($customer->id, ['image' => $image]);
            $files->assertExists('users/'.$image->hashName());
        } finally {
            DB::rollBack();
        }

        self::assertSame('users/previous.jpg', $customer->fresh()->image);
        self::assertSame(['users/previous.jpg'], $files->allFiles('users'));

        $replacement = UploadedFile::fake()->image('committed.jpg');
        request()->files->set('image', $replacement);
        $service->updateUserImage($customer->id, ['image' => $replacement]);
        self::assertSame('users/'.$replacement->hashName(), $customer->fresh()->image);
        self::assertSame(['users/'.$replacement->hashName()], $files->allFiles('users'));
    }

    public function test_profile_updates_preserve_valid_false_values_and_hide_persistence_details(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $customer = User::factory()->create(['tenant_id' => $tenant->id, 'dark_mode' => 1, 'preferable_language' => 'en']);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id)->actingAs($customer, 'user-api');
        $this->postJson('/api/user/v1/me/update', ['name' => '0'])->assertOk();
        self::assertSame('0', $customer->fresh()->name);
        $this->postJson('/api/user/v1/me/update-preferences', ['dark_mode' => false])->assertOk();
        self::assertSame(0, (int) $customer->fresh()->dark_mode);

        $events = User::getEventDispatcher();
        User::setEventDispatcher(clone $events);
        try {
            User::updating(static fn () => false);
            foreach (['update-language' => ['language' => 'ar'], 'update-preferences' => ['dark_mode' => true]] as $path => $body) {
                $this->postJson('/api/user/v1/me/'.$path, $body)->assertStatus(500)
                    ->assertJsonPath('success', false)->assertJsonMissingPath('errors');
            }
        } finally {
            User::setEventDispatcher($events);
        }

        self::assertSame(0, (int) $customer->fresh()->dark_mode);
    }

    public function test_rejected_global_toggles_and_restore_leave_the_account_unchanged(): void
    {
        $customer = User::factory()->create(['is_active' => 1]);
        $service = app(UserServiceInterface::class);
        $this->rejectUpdates(User::class, fn () => $service->toggleIsActive($customer->id));
        self::assertSame(1, (int) $customer->fresh()->is_active);

        $customer->update(['deleted_by_user_at' => now()]);
        $this->rejectUpdates(User::class, fn () => $service->restoreUserAccount($customer->id));
        self::assertNotNull($customer->fresh()->deleted_by_user_at);
    }

    public function test_rejected_local_access_change_is_never_acknowledged_or_applied_to_global_identity(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $customer = User::factory()->create(['tenant_id' => $tenant->id, 'is_active' => 1]);
        app(TenantContextInterface::class)->run($tenant, Surface::TENANT_ADMIN, Origin::AUTH_CLAIM, function () use ($customer): void {
            $service = app(UserServiceInterface::class);
            $this->rejectUpdates(TenantCustomer::class, fn () => $service->toggleIsActive($customer->id));
            $this->rejectUpdates(TenantCustomer::class, fn () => $service->updateOne(['blocked' => 1], $customer->id));
            $this->rejectUpdates(TenantCustomer::class, fn () => $service->deleteOne($customer->id));
        });
        $this->assertDatabaseHas('tenant_customers', ['tenant_id' => $tenant->id, 'user_id' => $customer->id, 'is_active' => 1, 'blocked' => 0]);
        $this->assertDatabaseHas('users', ['id' => $customer->id, 'is_active' => 1, 'blocked' => 0]);
    }

    public function test_rejected_initial_membership_is_never_returned_as_an_eligible_relationship(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $customer = User::factory()->create(['tenant_id' => null]);
        $events = TenantCustomer::getEventDispatcher();
        TenantCustomer::setEventDispatcher(clone $events);
        try {
            TenantCustomer::creating(static fn () => false);
            app(TenantCustomerRepositoryInterface::class)->ensureRelationship($tenant->id, $customer->id);
            self::fail('A membership must be persisted before it can be used.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not saved', $error->getMessage());
        } finally {
            TenantCustomer::setEventDispatcher($events);
        }
        $this->assertDatabaseMissing('tenant_customers', ['tenant_id' => $tenant->id, 'user_id' => $customer->id]);
    }

    public function test_rejected_initial_store_restriction_rolls_back_account_and_registration_facts(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $data = [
            'tenant_id' => $tenant->id, 'phone' => '+201099880012', 'email' => 'local-limits@example.test',
            'username' => 'local-limits', 'name' => 'Local restrictions', 'is_active' => 0, 'blocked' => 1,
        ];
        app(TenantContextInterface::class)->run($tenant, Surface::TENANT_ADMIN, Origin::AUTH_CLAIM, function () use ($data): void {
            $service = app(UserServiceInterface::class);
            $this->rejectUpdates(TenantCustomer::class, fn () => $service->createOne($data));
        });

        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $this->assertDatabaseMissing('tenant_customers', ['tenant_id' => $tenant->id]);
        $this->assertDatabaseMissing('customer_registration_facts', ['origin_tenant_id' => $tenant->id]);
        $this->assertDatabaseMissing('customer_relationship_facts', ['tenant_id' => $tenant->id]);
    }

    private function rejectUpdates(string $model, callable $operation): void
    {
        $events = $model::getEventDispatcher();
        $model::setEventDispatcher(clone $events);
        try {
            $model::updating(static fn () => false);
            $operation();
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not saved', $error->getMessage());

            return;
        } finally {
            $model::setEventDispatcher($events);
        }
        self::fail('A rejected account write must not signal success.');
    }
}
