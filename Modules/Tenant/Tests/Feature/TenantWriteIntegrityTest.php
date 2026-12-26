<?php

declare(strict_types=1);

namespace Modules\Tenant\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Admin\App\Models\Admin;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\Tenant\App\Contracts\TenantLifecycleServiceInterface;
use Modules\Tenant\App\Contracts\TenantSupportSessionInterface;
use Modules\Tenant\App\Enums\TenantDomainStatus;
use Modules\Tenant\App\Events\TenantCanonicalDomainChanged;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantDomain;
use Modules\Tenant\App\Models\TenantSupportSession;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Tests\TestCase;

final class TenantWriteIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create(['is_active' => 1]);
        $this->admin = Admin::factory()->superAdmin()->create()->refresh();
        config(['tenant.support_sessions_enabled' => true]);
    }

    public function test_rejected_suspension_does_not_revoke_staff_sessions_or_record_a_transition(): void
    {
        $staff = TenantAdmin::factory()->owner()->create(['tenant_id' => $this->tenant->id])->refresh();
        $service = app(TenantLifecycleServiceInterface::class);
        $before = $service->state($this->tenant->id);
        $this->reject(Tenant::class, 'updating', fn () => $service->change($this->tenant->id, 'suspend', 'Store owner requested maintenance', $before['lifecycle_version'], $this->admin));
        self::assertSame($before, $service->state($this->tenant->id));
        self::assertSame($staff->token_version, $staff->fresh()->token_version);
        self::assertDatabaseMissing('audit_logs', ['event' => 'tenant.suspend', 'tenant_id' => $this->tenant->id]);
    }

    public function test_cancelled_tenant_delete_preserves_the_row_and_rolls_back_audit(): void
    {
        $service = app(TenantLifecycleServiceInterface::class);
        $version = $service->state($this->tenant->id)['lifecycle_version'];
        $service->change($this->tenant->id, 'archive', 'Close this unused shop', $version, $this->admin);
        self::assertTrue($service->deletionPreview($this->tenant->id)['can_delete']);
        $this->reject(Tenant::class, 'deleting', fn () => $service->deleteEmptyTenant($this->tenant->id, $this->admin));
        self::assertDatabaseHas('tenants', ['id' => $this->tenant->id]);
        self::assertDatabaseMissing('audit_logs', ['event' => 'tenant.deleted', 'tenant_id' => $this->tenant->id]);
    }

    public function test_cancelled_domain_claim_is_never_acknowledged_or_audited(): void
    {
        $this->asOwner(function (TenantDomainServiceInterface $service, TenantAdmin $owner): void {
            $this->reject(TenantDomain::class, 'creating', fn () => $service->claim($this->tenant->id, 'claims.example.org', $owner));
        });
        self::assertDatabaseMissing('tenant_domains', ['tenant_id' => $this->tenant->id]);
        self::assertDatabaseMissing('audit_logs', ['event' => 'domain.claimed', 'tenant_id' => $this->tenant->id]);
    }

    public function test_cancelled_primary_change_preserves_existing_verified_hostname_and_rolls_back_side_effects(): void
    {
        $this->asOwner(function (TenantDomainServiceInterface $service, TenantAdmin $owner): void {
            $original = $this->verified('first.example.org');
            $replacement = $this->verified('next.example.org');
            $id = $this->tenant->id;
            $service->setPrimary($id, $original->id, $owner);
            $changes = [];
            Event::listen(TenantCanonicalDomainChanged::class, static function (TenantCanonicalDomainChanged $event) use (&$changes): void {
                $changes[] = $event->tenantId;
            });
            $this->reject(TenantDomain::class, 'updating', fn () => $service->setPrimary($id, $replacement->id, $owner));
            self::assertSame($id, (int) $original->fresh()->primary_tenant_id);
            self::assertNull($replacement->fresh()->primary_tenant_id);
            $this->reject(TenantDomain::class, 'updating', fn () => $service->revoke($id, $original->id, $owner));
            self::assertSame(TenantDomainStatus::VERIFIED, $original->fresh()->status);
            self::assertSame([], $changes);

            $service->revoke($id, $original->id, $owner);
            self::assertSame([$id], $changes);
            $this->reject(TenantDomain::class, 'updating', fn () => $service->claim($id, $original->hostname, $owner));
            self::assertSame(TenantDomainStatus::REVOKED, $original->fresh()->status);
        });
    }

    public function test_cancelled_support_session_open_does_not_return_an_unusable_identifier(): void
    {
        $support = app(TenantSupportSessionInterface::class);
        $this->reject(TenantSupportSession::class, 'creating', fn () => $support->open($this->tenant->id, $this->admin, 'Review store configuration'));
        self::assertDatabaseMissing('audit_logs', ['event' => 'tenant_support.opened']);
    }

    public function test_cancelled_support_revocation_is_not_audited_as_completed(): void
    {
        $support = app(TenantSupportSessionInterface::class);
        $session = $support->open($this->tenant->id, $this->admin, 'Review store configuration');
        $this->reject(TenantSupportSession::class, 'updating', fn () => $support->revoke($this->tenant->id, $session->public_id, $this->admin));
        self::assertNull($session->fresh()->revoked_at);
        self::assertDatabaseMissing('audit_logs', ['event' => 'tenant_support.revoked']);
    }

    private function asOwner(callable $check): void
    {
        $owner = TenantAdmin::factory()->owner()->create(['tenant_id' => $this->tenant->id])->refresh();
        app(TenantContextInterface::class)->run($this->tenant, Surface::TENANT_ADMIN, Origin::AUTH_CLAIM,
            fn () => $check(app(TenantDomainServiceInterface::class), $owner));
    }

    private function verified(string $hostname): TenantDomain
    {
        return TenantDomain::query()->create([
            'hostname' => $hostname, 'tenant_id' => $this->tenant->id, 'verified_hostname' => $hostname,
            'status' => TenantDomainStatus::VERIFIED, 'verified_at' => now(), 'verification_token' => str_repeat('a', 48),
        ]);
    }

    private function reject(string $model, string $event, callable $action): void
    {
        $events = $model::getEventDispatcher();
        $model::setEventDispatcher(clone $events);
        try {
            $model::$event(static fn () => false);
            $action();
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('rejected', $error->getMessage());

            return;
        } finally {
            $model::setEventDispatcher($events);
        }
        self::fail('The cancelled operation was acknowledged.');
    }
}
