<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Modules\Subscription\App\Models\SubscriptionPaymentSession;
use stdClass;

interface SubscriptionPaymentSessionRepositoryInterface
{
    public function findForInvoice(int $tenantId, int $invoiceId): ?SubscriptionPaymentSession;

    public function unresolvedForOtherInvoice(int $tenantId, int $invoiceId): bool;

    public function bindVerifiedReference(string $reference, string $orderId): ?SubscriptionPaymentSession;

    public function findByPublicId(int $tenantId, string $publicId): SubscriptionPaymentSession;

    public function findForProviderOrder(string $id): ?SubscriptionPaymentSession;

    public function startAttempt(int $tenantId, int $invoiceId, array $attributes): SubscriptionPaymentSession;

    public function automaticAttemptCount(int $tenantId, int $invoiceId): int;

    public function hasProviderIntegration(string $orderId, int $integrationId): bool;

    public function mandateState(int $tenantId): ?stdClass;

    public function revokeMandate(int $tenantId): bool;

    public function authorizeMandate(int $tenantId, int $actorId, int $invoiceId, string $encryptedToken): void;

    public function activeMandate(int $tenantId): ?stdClass;

    public function mandateAuthorized(int $tenantId, int $revision): bool;

    public function dueAutomaticInvoices(): iterable;

    public function lockSession(SubscriptionPaymentSession $session): SubscriptionPaymentSession;

    public function saveSession(SubscriptionPaymentSession $session, array $changes): void;
}
