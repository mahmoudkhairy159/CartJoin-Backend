<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use DateTimeInterface;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Models\MerchantOwnerSetup;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface MerchantOwnerSetupRepositoryInterface
{
    public function findByApplication(MerchantApplication $application): ?MerchantOwnerSetup;

    public function findByOwnedId(int $tenantId, int $setupId): ?MerchantOwnerSetup;

    public function activeTenant(int $tenantId, bool $lock = false): ?Tenant;

    public function owner(int $tenantId, string $phone, ?int $ownerId = null, bool $lock = false): ?TenantAdmin;

    public function deliveryPhone(MerchantOwnerSetup $setup): ?string;

    public function recordChallenge(MerchantOwnerSetup $setup, string $id, string $hash, DateTimeInterface $expiresAt): void;

    public function recordFailure(MerchantOwnerSetup $setup): void;

    public function completeSetup(MerchantOwnerSetup $setup, TenantAdmin $owner, #[\SensitiveParameter] string $password): void;

    public function recordDelivery(MerchantOwnerSetup $setup, int $status): void;
}
