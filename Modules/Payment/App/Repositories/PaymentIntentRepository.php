<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Contracts\PaymentIntentRepositoryInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;

class PaymentIntentRepository extends CustomBaseRepository implements PaymentIntentRepositoryInterface
{
    public function model(): string
    {
        return PaymentIntent::class;
    }

    public function intentForCase(int $tenantId, int $intentId): ?PaymentIntent
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->find($intentId);
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): PaymentIntent
    {
        return parent::createOne($data) ?: throw new \RuntimeException('Unable to create the payment intent.');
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

    public function latestForInvoice(int $tenantId, int $invoiceId): ?PaymentIntent
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)->latest('id')->first();
    }

    private function openHosted(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('provider', PaymentGatewayProvider::PAYMOB->value)->whereIn('status', [
                PaymentIntentStatusCode::PENDING->value, PaymentIntentStatusCode::REQUIRES_ACTION->value,
                PaymentIntentStatusCode::PROCESSING->value,
            ]);
    }

    public function hasOpenHostedAttempt(int $tenantId, ?int $invoiceId = null): bool
    {
        return $this->openHosted($tenantId)->when($invoiceId !== null, fn ($query) => $query->where('invoice_id', $invoiceId))
            ->exists();
    }

    public function openHostedInvoiceIds(int $tenantId, array $invoiceIds): array
    {
        return $this->openHosted($tenantId)->whereIn('invoice_id', $invoiceIds)->distinct()->pluck('invoice_id')->all();
    }

    public function uniqueProviderIntent(string $provider, string $reference, bool $processingOnly = false): ?PaymentIntent
    {
        $matches = $this->model->newQuery()->where('provider', $provider)->where('provider_intent_id', $reference)
            ->when($processingOnly, fn ($query) => $query->where('status', PaymentIntentStatusCode::PROCESSING->value))
            ->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function anotherIntentUses(PaymentIntent $intent, string $reference): bool
    {
        return $this->model->newQuery()->where('tenant_id', $intent->tenant_id)->where('provider', $intent->provider)
            ->where('provider_intent_id', $reference)->where('id', '!=', $intent->id)->exists();
    }

    public function lockIntent(int $tenantId, ?int $intentId): ?PaymentIntent
    {
        return $intentId === null ? null : $this->model->newQuery()->where('tenant_id', $tenantId)
            ->lockForUpdate()->find($intentId);
    }

    public function lockIntentOrFail(int $tenantId, int $intentId): PaymentIntent
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($intentId);
    }

    public function recordAllocations(PaymentIntent $intent, array $allocations): void
    {
        foreach ($intent->orderAllocations()->createMany($allocations) as $allocation) {
            if (! $allocation->exists) {
                throw new \RuntimeException('Payment allocation was not persisted.');
            }
        }
    }

    public function hasAllocations(PaymentIntent $intent): bool
    {
        return $intent->orderAllocations()->where('tenant_id', $intent->tenant_id)->exists();
    }

    public function allocations(PaymentIntent $intent): Collection
    {
        return $intent->orderAllocations()->where('tenant_id', $intent->tenant_id)->get();
    }

    public function changeCodIntent(Payment $payment, array $changes): void
    {
        $this->model->newQuery()->where('tenant_id', $payment->tenant_id)->where('invoice_id', $payment->invoice_id)
            ->where('provider', PaymentGatewayProvider::COD->value)->whereKey($payment->payment_intent_id)->update($changes);
    }

    public function saveChanges(PaymentIntent $record, array $changes): void
    {
        if (! $record->forceFill($changes)->save()) {
            throw new \RuntimeException('Payment intent changes were not persisted.');
        }
    }
}
