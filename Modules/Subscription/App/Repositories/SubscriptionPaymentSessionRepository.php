<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Subscription\App\Models\SubscriptionPaymentSession;

final class SubscriptionPaymentSessionRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return SubscriptionPaymentSession::class;
    }

    public function findForInvoice(int $tenantId, int $invoiceId): ?SubscriptionPaymentSession
    {
        return SubscriptionPaymentSession::query()->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)->first();
    }

    public function findForProviderOrder(string $id): ?SubscriptionPaymentSession
    {
        return SubscriptionPaymentSession::query()->where('provider_order_id', $id)->first();
    }
}
