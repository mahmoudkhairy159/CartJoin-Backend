<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Observers;

use Modules\Subscription\App\Repositories\BillingNoticeRepository;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class BillingNoticeRecipientObserver
{
    public function __construct(private BillingNoticeRepository $notices) {}

    public function updated(TenantAdmin $account): void
    {
        if ($account->wasChanged(['email', 'tenant_id'])) {
            $this->notices->clearAddressProof((int) $account->getOriginal('tenant_id'), (int) $account->id);
        }
        if ($account->wasChanged('tenant_id')) {
            $this->notices->removeDelegate((int) $account->getOriginal('tenant_id'), (int) $account->id);
        }
    }
}
