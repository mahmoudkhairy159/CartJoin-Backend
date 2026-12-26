<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Webhook\App\Contracts\TenantWebhookDeliveryRepositoryInterface;
use Modules\Webhook\App\Contracts\TenantWebhookReplayRequestRepositoryInterface;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Jobs\DeliverWebhookJob;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Notifications\WebhookDeliveryExhaustedNotification;
use Modules\Webhook\App\Support\WebhookEventCatalog;
use Throwable;

/**
 * Durable dispatch/attempt recovery for outbound webhook deliveries.
 *
 * Two recovery paths run from the five-minute sweeper:
 *
 * - Abandoned-lease repair: a worker that died after reserving an attempt
 *   (row claimed, attempt ledger opened) left the delivery stranded. The
 *   abandoned attempt is closed with an error and, when automatic attempts
 *   remain under the bounded ceiling, the delivery is made due again — the
 *   next claim re-drives it without ever exceeding six automatic attempts.
 * - Due-dispatch recovery: a delivery whose enqueue after commit was lost
 *   (queue transport failure, dead worker before reservation). Claiming a due
 *   row does NOT consume an automatic attempt — attempts only increment when
 *   DeliverWebhookJob actually reserves a network attempt.
 *
 * Losing an enqueue therefore never fabricates a network attempt, and an
 * interrupted reserved attempt is recorded and recovered without a seventh
 * automatic attempt.
 */
final class WebhookRecoveryService
{
    private const ABANDONED_ATTEMPT_ERROR = 'Abandoned: reserved attempt exceeded its lease before completion.';

    public function __construct(
        private readonly TenantWebhookDeliveryRepositoryInterface $deliveries,
        private readonly TenantWebhookReplayRequestRepositoryInterface $replayRequests,
    ) {}

    public function recover(int $tenantId): void
    {
        $this->repairAbandonedLeases($tenantId);
        $this->dispatchDueDeliveries($tenantId);
        $this->dispatchDueReplays($tenantId);
    }

    public function repairAbandonedLeases(int $tenantId): int
    {
        $boundary = now()->subSeconds(WebhookEventCatalog::ATTEMPT_LEASE_SECONDS);
        $ids = $this->deliveries->queryAbandonedLeases($tenantId, $boundary)->lazyById(100);
        $repaired = 0;

        foreach ($ids as $candidate) {
            $repaired += (int) (bool) DB::transaction(function () use ($candidate, $tenantId, $boundary): bool {
                $delivery = $this->deliveries->findLockedForRecovery($tenantId, (int) $candidate->id);
                if (! $delivery) {
                    return false;
                }

                $abandoned = $this->deliveries->abandonedAttempts($delivery, $boundary);
                if ($abandoned->isEmpty()) {
                    return false;
                }

                foreach ($abandoned as $attempt) {
                    $this->deliveries->completeAttempt($attempt, ['completed_at' => now(), 'error' => self::ABANDONED_ATTEMPT_ERROR, 'failure_code' => 'abandoned']);
                    $this->replayRequests->completeForAttempt((int) $delivery->tenant_id, (int) $delivery->id, $attempt->replay_request_id, [
                        'status' => TenantWebhookDeliveryStatus::FAILED->value,
                        'error' => self::ABANDONED_ATTEMPT_ERROR,
                    ]);
                }
                if ($abandoned->every(fn ($attempt) => $attempt->trigger === WebhookAttemptTrigger::MANUAL)) {
                    return true;
                }
                $delivery->refresh();

                if (in_array($delivery->status, [TenantWebhookDeliveryStatus::DELIVERED, TenantWebhookDeliveryStatus::CANCELLED], true)) {
                    return true;
                }

                $webhook = $this->deliveries->lockEndpoint($delivery);
                if (! $webhook || ! ($delivery->event_type === 'webhook.test' ? $webhook->canRunTest() : $webhook->isDeliverable()) || ! $delivery->targets($webhook)) {
                    $this->deliveries->transition($delivery, [
                        'status' => TenantWebhookDeliveryStatus::CANCELLED,
                        'next_retry_at' => null,
                        'cancellation_reason' => $webhook && ! $delivery->targets($webhook) ? 'destination_changed' : 'endpoint_unavailable',
                    ]);

                    return true;
                }

                if ((int) $delivery->attempt_count >= WebhookEventCatalog::MAX_AUTOMATIC_ATTEMPTS) {
                    $this->deliveries->transition($delivery, [
                        'status' => TenantWebhookDeliveryStatus::EXHAUSTED,
                        'next_retry_at' => null,
                        'exhausted_at' => now(),
                        'last_error' => self::ABANDONED_ATTEMPT_ERROR,
                    ]);
                    WebhookDeliveryExhaustedNotification::record($delivery);

                    return true;
                }

                if ($delivery->event_type === 'webhook.test') {
                    $this->deliveries->transition($delivery, [
                        'status' => TenantWebhookDeliveryStatus::FAILED,
                        'next_retry_at' => null,
                        'last_error' => self::ABANDONED_ATTEMPT_ERROR,
                    ]);

                    return true;
                }

                // A live retry schedule slot: the next due-dispatch claim
                // re-drives it as a fresh automatic attempt.
                if ($delivery->event_type !== 'webhook.test') {
                    $this->deliveries->transition($delivery, ['next_retry_at' => now()]);
                }

                return true;
            });
        }

        if ($repaired > 0) {
            Log::warning('Recovered abandoned outbound webhook attempts.', [
                'tenant_id' => $tenantId,
                'deliveries_repaired' => $repaired,
            ]);
        }

        return $repaired;
    }

    public function dispatchDueDeliveries(int $tenantId): int
    {
        $ids = $this->deliveries->queryDueForDispatch($tenantId)->lazyById(100);
        $claimed = 0;

        foreach ($ids as $candidate) {
            $claimed += (int) (bool) DB::transaction(function () use ($candidate, $tenantId): bool {
                $delivery = $this->deliveries->findLockedForRecovery($tenantId, (int) $candidate->id);
                if (! $delivery
                    || $delivery->next_retry_at === null
                    || $delivery->next_retry_at->isFuture()
                    || ! in_array($delivery->status, [TenantWebhookDeliveryStatus::PENDING, TenantWebhookDeliveryStatus::FAILED], true)
                    || (int) $delivery->attempt_count >= WebhookEventCatalog::MAX_AUTOMATIC_ATTEMPTS
                    || $this->deliveries->hasOpenAttempt($tenantId, (int) $delivery->id)) {
                    return false;
                }

                $this->deliveries->transition($delivery, ['next_retry_at' => now()->addSeconds(WebhookEventCatalog::DISPATCH_LEASE_SECONDS), 'status' => TenantWebhookDeliveryStatus::PENDING]);

                DB::afterCommit(function () use ($delivery): void {
                    try {
                        DeliverWebhookJob::dispatch(
                            deliveryId: (int) $delivery->id,
                            tenantId: (int) $delivery->tenant_id,
                            trigger: $delivery->event_type === 'webhook.test'
                                ? WebhookAttemptTrigger::TEST->value
                                : WebhookAttemptTrigger::AUTOMATIC->value,
                        );
                    } catch (Throwable $exception) {
                        // Keep the row due; the next sweep retries the enqueue.
                        // No automatic attempt was consumed.
                        $this->keepDueAfterEnqueueFailure($delivery);
                        Log::error('Outbound webhook recovery enqueue failed; delivery left due.', [
                            'tenant_id' => (int) $delivery->tenant_id,
                            'delivery_id' => (int) $delivery->id,
                            'exception' => $exception::class,
                        ]);
                    }
                });

                return true;
            });
        }

        return $claimed;
    }

    private function dispatchDueReplays(int $tenantId): void
    {
        foreach ($this->replayRequests->due($tenantId)->lazyById(100) as $request) {
            $claimed = $this->replayRequests->due($tenantId)->whereKey($request->id)->update([
                'next_dispatch_at' => now()->addSeconds(WebhookEventCatalog::DISPATCH_LEASE_SECONDS),
            ]);
            if ($claimed !== 1) {
                continue;
            }

            try {
                DeliverWebhookJob::dispatch((int) $request->tenant_webhook_delivery_id, $tenantId, WebhookAttemptTrigger::MANUAL->value, replayRequestId: (int) $request->id);
            } catch (Throwable $exception) {
                Log::warning('Webhook replay recovery enqueue failed.', [
                    'tenant_id' => $tenantId,
                    'replay_request_id' => $request->id,
                    'exception' => $exception::class,
                ]);
            }
        }
    }

    private function keepDueAfterEnqueueFailure(TenantWebhookDelivery $delivery): void
    {
        try {
            $this->deliveries->makeEnqueueFailureDue((int) $delivery->tenant_id, (int) $delivery->id, $delivery->next_retry_at);
        } catch (Throwable) {
            // If the restore itself fails, the committed dispatch lease
            // still expires and makes the silent loss recoverable.
        }
    }
}
