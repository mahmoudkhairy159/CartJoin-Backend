<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\Subscription\App\Contracts\MerchantOwnerSetupRepositoryInterface;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Models\MerchantOwnerSetup;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Prettus\Repository\Eloquent\BaseRepository;

final class MerchantOwnerSetupRepository extends BaseRepository implements MerchantOwnerSetupRepositoryInterface
{
    public function model(): string
    {
        return MerchantOwnerSetup::class;
    }

    public function findByApplication(MerchantApplication $application): ?MerchantOwnerSetup
    {
        return MerchantOwnerSetup::query()->where('tenant_id', $application->tenant_id)
            ->where('application_id', $application->id)->lockForUpdate()->first();
    }

    public function findByOwnedId(int $tenantId, int $setupId): ?MerchantOwnerSetup
    {
        return MerchantOwnerSetup::query()->where('tenant_id', $tenantId)->whereKey($setupId)->lockForUpdate()->first();
    }

    public function activeTenant(int $tenantId, bool $lock = false): ?Tenant
    {
        return Tenant::withoutActiveScope()->whereKey($tenantId)->where('is_active', 1)
            ->whereNull('archived_at')->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function owner(int $tenantId, string $phone, ?int $ownerId = null, bool $lock = false): ?TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->where('phone', $phone)
            ->when($ownerId !== null, fn (Builder $query) => $query->whereKey($ownerId))
            ->where('is_owner', 1)->where('is_active', 1)->where('blocked', 0)
            ->whereNull('deleted_by_user_at')->whereNull('last_login_at')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function deliveryPhone(MerchantOwnerSetup $setup): ?string
    {
        return MerchantApplication::query()->where('tenant_id', $setup->tenant_id)
            ->whereKey($setup->application_id)->value('phone');
    }

    public function recordChallenge(MerchantOwnerSetup $setup, string $id, string $hash, DateTimeInterface $expiresAt): void
    {
        $this->saveSetup($setup, [
            'challenge_id' => $id, 'otp_hash' => $hash, 'attempts' => 0,
            'delivery_status' => MerchantOwnerSetup::QUEUED, 'expires_at' => $expiresAt,
        ]);
    }

    public function recordFailure(MerchantOwnerSetup $setup): void
    {
        if (! $setup->exists || $setup->increment('attempts') !== 1) {
            throw new \RuntimeException('MerchantOwnerSetup write was rejected.');
        }
    }

    public function completeSetup(MerchantOwnerSetup $setup, TenantAdmin $owner, #[\SensitiveParameter] string $password): void
    {
        if ((int) $owner->tenant_id !== (int) $setup->tenant_id || (int) $owner->id !== (int) $setup->owner_id
            || ! $owner->forceFill(['password' => $password, 'phone_verified_at' => now()])->save()) {
            throw new \RuntimeException('TenantAdmin write was rejected.');
        }
        $this->saveSetup($setup, ['completed_at' => now()]);
    }

    public function recordDelivery(MerchantOwnerSetup $setup, int $status): void
    {
        $this->saveSetup($setup, ['delivery_status' => $status]);
    }

    private function saveSetup(MerchantOwnerSetup $setup, array $changes): void
    {
        if (! $setup->update($changes)) {
            throw new \RuntimeException('MerchantOwnerSetup write was rejected.');
        }
    }
}
