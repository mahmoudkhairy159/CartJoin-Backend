<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Support\Facades\DB;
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
        return SubscriptionPaymentSession::query()->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)->latest('id')->first();
    }

    public function unresolvedForOtherInvoice(int $tenantId, int $invoiceId): bool
    {
        return SubscriptionPaymentSession::query()->where('tenant_id', $tenantId)
            ->where('invoice_id', '<>', $invoiceId)->whereNull('resolved_at')->exists();
    }

    public function bindVerifiedReference(string $reference, string $orderId): ?SubscriptionPaymentSession
    {
        return DB::transaction(function () use ($reference, $orderId): ?SubscriptionPaymentSession {
            $session = SubscriptionPaymentSession::query()->where('public_id', substr($reference, 7))->lockForUpdate()->first();
            if ($session === null || ($session->provider_order_id !== null && $session->provider_order_id !== $orderId)) {
                return null;
            }
            if ($session->provider_order_id === null) {
                $session->update(['provider_order_id' => $orderId]);
            }

            return $session;
        }, 3);
    }

    public function findByPublicId(int $tenantId, string $publicId): SubscriptionPaymentSession
    {
        return SubscriptionPaymentSession::query()->where('tenant_id', $tenantId)->where('public_id', $publicId)->firstOrFail();
    }

    public function findForProviderOrder(string $id): ?SubscriptionPaymentSession
    {
        return SubscriptionPaymentSession::query()->where('provider_order_id', $id)->first();
    }
}
