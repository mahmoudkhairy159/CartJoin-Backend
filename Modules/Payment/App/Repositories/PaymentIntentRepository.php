<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Models\PaymentIntent;

class PaymentIntentRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return PaymentIntent::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): PaymentIntent
    {
        return parent::createOne($data);
    }

    /**
     * $id is intentionally untyped — BaseRepository::update(array $attributes, $id)
     * declares it without a type, and PHP's LSP override rules forbid a child
     * class from adding a parameter type a concrete parent left untyped
     * (unlike interfaces, this is a hard fatal error, not a lint warning).
     */
    public function update(array $data, $id): PaymentIntent
    {
        // CustomBaseRepository::updateOne() returns a BOOL (it ends in
        // `return $model->update($data)`), never the model — returning it
        // straight through made this method a guaranteed TypeError on every
        // call, success or failure, which took out every non-zero-total
        // payment initiation (online and manual alike). Re-read through the
        // same tenant predicate updateOne itself applies, so a caller without
        // tenant context fails loudly here instead of silently receiving a
        // row it was never scoped to see.
        if (! parent::updateOne($data, $id)) {
            throw new \RuntimeException("Failed to update payment intent [{$id}].");
        }

        return $this->applyTenantPredicate($this->model->newQuery())->findOrFail($id);
    }

    public function latestPaidHostedOrder(int $tenantId, int $userId, string $merchant): ?string
    {
        return PaymentIntent::query()->where('payment_intents.tenant_id', $tenantId)
            ->join('invoices', 'invoices.id', '=', 'payment_intents.invoice_id')
            ->join('payments', 'payments.payment_intent_id', '=', 'payment_intents.id')
            ->where('invoices.tenant_id', $tenantId)->where('invoices.user_id', $userId)
            ->where('payments.tenant_id', $tenantId)->whereNotNull('payments.paid_at')
            ->where('payment_intents.provider', 'paymob')
            ->where('payment_intents.metadata->hosted_merchant', $merchant)
            ->orderByDesc('payments.paid_at')->orderByDesc('payment_intents.id')
            ->value('payment_intents.provider_intent_id');
    }

    public function findByProviderIntentId(string $provider, string $providerIntentId): ?PaymentIntent
    {
        return PaymentIntent::where('provider', $provider)
            ->where('provider_intent_id', $providerIntentId)
            ->first();
    }

    public function findByOrderId(int $orderId): ?PaymentIntent
    {
        return PaymentIntent::where('order_id', $orderId)
            ->latest()
            ->first();
    }
}
