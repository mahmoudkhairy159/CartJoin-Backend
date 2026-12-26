<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Subscription\App\Contracts\SubscriptionPaymentSessionRepositoryInterface;
use Modules\Subscription\App\Enums\BillingInvoiceStatus;
use Modules\Subscription\App\Models\SubscriptionPaymentSession;
use stdClass;

final class SubscriptionPaymentSessionRepository extends CustomBaseRepository implements SubscriptionPaymentSessionRepositoryInterface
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
                $this->saveSession($session, ['provider_order_id' => $orderId]);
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

    public function startAttempt(int $tenantId, int $invoiceId, array $attributes): SubscriptionPaymentSession
    {
        $session = $this->model->newQuery()->create(['tenant_id' => $tenantId, 'invoice_id' => $invoiceId] + $attributes);
        if (! $session->exists) {
            throw new \RuntimeException('SubscriptionPaymentSession write was rejected.');
        }

        return $session;
    }

    public function automaticAttemptCount(int $tenantId, int $invoiceId): int
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)
            ->where('is_automatic', 1)->count();
    }

    public function hasProviderIntegration(string $orderId, int $integrationId): bool
    {
        return $this->model->newQuery()->where('provider_order_id', $orderId)->where('integration_id', $integrationId)->exists();
    }

    public function mandateState(int $tenantId): ?stdClass
    {
        return DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)->first(['accepted_at', 'revoked_at']);
    }

    public function revokeMandate(int $tenantId): bool
    {
        return DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)->whereNull('revoked_at')
            ->increment('revision', 1, ['provider_token' => null, 'revoked_at' => now(), 'updated_at' => now()]) > 0;
    }

    public function authorizeMandate(int $tenantId, int $actorId, int $invoiceId, string $encryptedToken): void
    {
        $old = DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)->first(['revision', 'created_at']);
        $authorized = DB::table('subscription_renewal_mandates')->updateOrInsert(['tenant_id' => $tenantId], [
            'payer_id' => $actorId, 'invoice_id' => $invoiceId, 'provider_token' => $encryptedToken,
            'revision' => ($old->revision ?? 0) + 1, 'accepted_at' => now(), 'revoked_at' => null,
            'created_at' => $old->created_at ?? now(), 'updated_at' => now(),
        ]);
        if (! $authorized) {
            throw new \RuntimeException('Subscription renewal mandate write was rejected.');
        }
    }

    public function activeMandate(int $tenantId): ?stdClass
    {
        return DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)->whereNull('revoked_at')
            ->first(['payer_id', 'invoice_id', 'revision', 'provider_token']);
    }

    public function mandateAuthorized(int $tenantId, int $revision): bool
    {
        return DB::table('subscription_renewal_mandates')->where('tenant_id', $tenantId)
            ->where('revision', $revision)->whereNull('revoked_at')->exists();
    }

    public function dueAutomaticInvoices(): iterable
    {
        return DB::table('subscription_invoices as invoices')
            ->join('subscription_renewal_mandates as mandates', 'invoices.tenant_id', '=', 'mandates.tenant_id')
            ->join('tenant_subscriptions as terms', fn ($join) => $join->on('invoices.subscription_id', '=', 'terms.id')
                ->on('invoices.tenant_id', '=', 'terms.tenant_id'))
            ->join('tenants', 'invoices.tenant_id', '=', 'tenants.id')->where('tenants.is_active', 1)
            ->whereNull('mandates.revoked_at')->whereNotNull('mandates.provider_token')
            ->where('terms.cancel_at_period_end', 0)->where('terms.paid_grace_ends_at', '>', now())
            ->whereColumn('terms.period_ends_at', 'invoices.period_starts_at')->where('invoices.due_at', '<=', now())
            ->whereIn('invoices.status', [BillingInvoiceStatus::PENDING->value, BillingInvoiceStatus::FAILED->value])
            ->select(['invoices.id', 'invoices.tenant_id'])->lazyById(100, 'invoices.id', 'id');
    }

    public function lockSession(SubscriptionPaymentSession $session): SubscriptionPaymentSession
    {
        return $this->model->newQuery()->where('tenant_id', $session->tenant_id)
            ->where('invoice_id', $session->invoice_id)->whereKey($session->id)->lockForUpdate()->firstOrFail();
    }

    public function saveSession(SubscriptionPaymentSession $session, array $changes): void
    {
        if (! $session->update($changes)) {
            throw new \RuntimeException('SubscriptionPaymentSession write was rejected.');
        }
    }
}
