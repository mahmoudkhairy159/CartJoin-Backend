<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Contracts\TenantAdminInvitationServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantOwnershipTransferInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminInvitation;
use Modules\TenantAdmin\App\Models\TenantOwnershipTransfer;
use Modules\TenantAdmin\App\Models\TenantRole;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class TenantStaffPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'StaffPassword!24';

    private Tenant $tenant;

    private TenantAdmin $owner;

    private TenantAdmin $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create([
            'code' => 'STAFF',
            'email' => 'tenant@example.test',
            'phone' => '+1000000001',
            'is_active' => true,
        ]);
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 'all']);

        foreach (['owner', 'target'] as $index => $name) {
            $this->{$name} = TenantAdmin::create([
                'tenant_id' => $this->tenant->id,
                'role_id' => $role->id,
                'name' => $name,
                'username' => $name,
                'email' => $name.'@example.test',
                'phone' => '+200000000'.$index,
                'password' => self::PASSWORD,
                'is_active' => true,
                'is_owner' => $name === 'owner',
            ]);
        }
    }

    public function test_ownership_transfer_refuses_foreign_role_even_for_local_target(): void
    {
        $other = Tenant::create(['code' => 'OTHER', 'email' => 'other@example.test', 'phone' => '+1000000002', 'is_active' => true]);
        $foreign = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 'all']);
        $this->target->update(['role_id' => $foreign->id]);

        try {
            app(TenantOwnershipTransferInterface::class)->request($this->tenant->id, $this->owner, $this->target->id, 'Transfer', self::PASSWORD);
            $this->fail('A foreign role cannot qualify a new owner.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame(0, TenantOwnershipTransfer::count());
    }

    public function test_rejected_transfer_receipt_rolls_back_owner_change_and_can_be_retried(): void
    {
        $transfers = app(TenantOwnershipTransferInterface::class);
        $transfer = $transfers->request($this->tenant->id, $this->owner, $this->target->id, 'Transfer', self::PASSWORD);
        $accept = fn () => $transfers->accept($this->tenant->id, $this->target, $transfer['id'], self::PASSWORD);
        $this->rejectUpdate(TenantOwnershipTransfer::class, $accept);
        $this->assertTrue((bool) $this->owner->fresh()->is_owner);
        $this->assertFalse((bool) $this->target->fresh()->is_owner);
        $this->assertSame($transfer, $transfers->pending($this->tenant->id, $this->owner));

        $accept();
        $this->assertFalse((bool) $this->owner->fresh()->is_owner);
        $this->assertTrue((bool) $this->target->fresh()->is_owner);
        $this->assertNull($transfers->pending($this->tenant->id, $this->owner));
    }

    public function test_rejected_invitation_receipt_rolls_back_new_admin_and_can_be_retried(): void
    {
        $invitation = TenantAdminInvitation::create([
            'tenant_id' => $this->tenant->id, 'role_id' => $this->owner->role_id, 'invited_by_id' => $this->owner->id,
            'token_hash' => hash('sha256', 'invite'), 'expires_at' => now()->addHour(), 'name' => 'Invitee',
            'email' => 'invitee@example.test', 'phone' => '+2000000003',
        ]);
        $accept = fn () => app(TenantAdminInvitationServiceInterface::class)->accept($this->tenant, 'invite', self::PASSWORD);
        $this->rejectUpdate(TenantAdminInvitation::class, $accept);
        $this->assertDatabaseMissing('tenant_admins', ['email' => $invitation->email]);
        $this->assertNull($invitation->fresh()->accepted_at);

        $accept();
        $this->assertDatabaseHas('tenant_admins', ['id' => $invitation->fresh()->accepted_by_id, 'email' => $invitation->email]);
    }

    private function rejectUpdate(string $model, callable $operation): void
    {
        $events = Model::getEventDispatcher();
        Model::setEventDispatcher(clone $events);
        try {
            $model::updating(static fn () => false);
            $operation();
            $this->fail('Expected the rejected update to abort the transaction.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not saved', $e->getMessage());
        } finally {
            Model::setEventDispatcher($events);
        }
    }
}
