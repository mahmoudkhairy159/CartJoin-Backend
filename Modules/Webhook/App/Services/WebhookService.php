<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Webhook\App\Contracts\TenantWebhookDeliveryRepositoryInterface;
use Modules\Webhook\App\Contracts\TenantWebhookReplayRequestRepositoryInterface;
use Modules\Webhook\App\Contracts\TenantWebhookRepositoryInterface;
use Modules\Webhook\App\Contracts\WebhookDispatcherServiceInterface;
use Modules\Webhook\App\Contracts\WebhookServiceInterface;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Jobs\DeliverWebhookJob;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Support\WebhookEventCatalog;
use Modules\Webhook\App\Support\WebhookSignatures;
use Throwable;

final class WebhookService implements WebhookServiceInterface
{
    public function __construct(
        private readonly TenantWebhookRepositoryInterface $webhooks,
        private readonly TenantWebhookDeliveryRepositoryInterface $deliveries,
        private readonly SubscriberUrlValidator $urlValidator,
        private readonly WebhookDispatcherServiceInterface $dispatcher,
        private readonly TenantWebhookReplayRequestRepositoryInterface $replayRequests,
    ) {}

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->webhooks->queryForTenant($tenantId, $filters)->paginate(ApiPagination::limit($perPage));
    }

    public function createForTenant(int $tenantId, array $data): array
    {
        $this->urlValidator->validate((string) $data['url']);
        $secret = $this->newSecret();
        $events = array_values(array_unique($data['events']));
        sort($events);

        return DB::transaction(function () use ($tenantId, $data, $secret, $events): array {
            app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.webhooks.create');

            /** @var TenantWebhook $webhook */
            $webhook = $this->webhooks->registerEndpoint([
                'tenant_id' => $tenantId,
                'url' => $data['url'],
                'url_origin' => SubscriberUrlValidator::origin($data['url']),
                'secret' => $secret,
                'events' => $events,
                'is_active' => 0,
                'verification_required' => 1,
                'name' => $data['name'] ?? null,
                'secret_last_rotated_at' => now(),
            ]);

            return ['webhook' => $webhook, 'secret' => $secret];
        });
    }

    public function findForTenant(int $tenantId, int|string $id): ?TenantWebhook
    {
        return $this->webhooks->findForTenant($tenantId, $id);
    }

    public function updateForTenant(int $tenantId, int|string $id, array $data): ?TenantWebhook
    {
        $webhook = $this->findForTenant($tenantId, $id);
        if (! $webhook) {
            return null;
        }
        if (array_key_exists('url', $data)) {
            $this->urlValidator->validate((string) $data['url']);
        }
        if (array_key_exists('events', $data)) {
            $data['events'] = array_values(array_unique($data['events']));
            sort($data['events']);
        }

        return DB::transaction(function () use ($tenantId, $id, $data): ?TenantWebhook {
            $this->webhooks->lockTenant($tenantId);
            $webhook = $this->webhooks->queryForTenant($tenantId)->whereKey($id)->lockForUpdate()->first();
            if ($webhook === null) {
                return null;
            }
            if ((int) ($data['is_active'] ?? 0) === 1 && $webhook->blocked_at !== null) {
                throw ValidationException::withMessages(['is_active' => [__('webhook::app.errors.blocked')]]);
            }
            $willBeActive = (bool) ($data['is_active'] ?? $webhook->is_active);
            $changedEndpoint = array_key_exists('url', $data) && $data['url'] !== $webhook->url;
            $additionalEvents = array_diff($data['events'] ?? [], $webhook->events ?? []);
            if ($willBeActive && (! $webhook->is_active || $changedEndpoint || $additionalEvents !== [])) {
                app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.webhooks.create');
            }
            if (! $changedEndpoint && $willBeActive && ! $webhook->canActivate()) {
                throw ValidationException::withMessages(['is_active' => [__('webhook::app.errors.verification-required')]]);
            }
            $removedEvents = array_diff($webhook->events ?? [], $data['events'] ?? $webhook->events ?? []);
            if ($changedEndpoint || $removedEvents !== [] || ($webhook->is_active && ! $willBeActive)) {
                $data['destination_generation'] = $webhook->destination_generation + 1;
                if (! $changedEndpoint && $webhook->verified_generation === $webhook->destination_generation) {
                    $data['verified_generation'] = $data['destination_generation'];
                }
            }
            if (! $webhook->is_active && $willBeActive) {
                $data += ['disabled_at' => null, 'failure_started_at' => null, 'consecutive_failures' => 0];
            }
            if ($changedEndpoint) {
                $data['url_origin'] = SubscriberUrlValidator::origin($data['url']);
                $data['is_active'] = 0;
                $data += [
                    'verification_required' => 1,
                    'verified_generation' => null,
                    'verified_at' => null,
                    'previous_secret' => null,
                    'previous_secret_expires_at' => null,
                ];
            }
            $this->webhooks->updateEndpoint($webhook, $data);

            return $webhook->fresh();
        });
    }

    public function deleteForTenant(int $tenantId, int|string $id): bool
    {
        return DB::transaction(function () use ($tenantId, $id): bool {
            $webhook = $this->webhooks->queryForTenant($tenantId)->whereKey($id)->lockForUpdate()->first();
            if ($webhook === null) {
                return false;
            }

            $this->webhooks->updateEndpoint($webhook, [
                'removed_at' => now(),
                'is_active' => 0,
                'destination_generation' => $webhook->destination_generation + 1,
                'secret' => $this->newSecret(),
                'previous_secret' => null,
                'previous_secret_expires_at' => null,
                'url' => $webhook->url_origin ?? 'https://removed.invalid',
            ]);

            return true;
        });
    }

    public function rotateSecretForTenant(int $tenantId, int|string $id, int $overlapHours = 0): ?array
    {
        if ($overlapHours < 0 || $overlapHours > WebhookSignatures::MAX_OVERLAP_HOURS) {
            throw new \InvalidArgumentException('Invalid webhook signing overlap.');
        }

        return DB::transaction(function () use ($tenantId, $id, $overlapHours): ?array {
            $webhook = $this->webhooks->queryForTenant($tenantId)->whereKey($id)->lockForUpdate()->first();
            if ($webhook === null) {
                return null;
            }
            $now = now()->toImmutable();
            abort_if($overlapHours > 0 && $webhook->hasSecretOverlap($now), 409, __('webhook::app.errors.rotation-in-progress'));
            $secret = $this->newSecret();
            $this->webhooks->updateEndpoint($webhook, [
                'secret' => $secret,
                'secret_version' => $webhook->secret_version + 1,
                'previous_secret' => $overlapHours > 0 ? $webhook->secret : null,
                'previous_secret_expires_at' => $overlapHours > 0 ? $now->addHours($overlapHours) : null,
                'secret_last_rotated_at' => $now,
            ]);
            app(AuditLogServiceInterface::class)->recordTransactional($tenantId, 'webhook.signing-key-rotated', $webhook, [
                'version' => (int) $webhook->secret_version,
                'overlap_hours' => $overlapHours,
            ], auth('tenant-api')->user());

            return ['webhook' => $webhook, 'secret' => $secret];
        });
    }

    public function revokePreviousSecretForTenant(int $tenantId, int|string $id): ?TenantWebhook
    {
        return DB::transaction(function () use ($tenantId, $id): ?TenantWebhook {
            $webhook = $this->webhooks->queryForTenant($tenantId)->whereKey($id)->lockForUpdate()->first();
            if ($webhook !== null && $webhook->previous_secret !== null) {
                $this->webhooks->updateEndpoint($webhook, ['previous_secret' => null, 'previous_secret_expires_at' => null]);
                app(AuditLogServiceInterface::class)->recordTransactional($tenantId, 'webhook.previous-signing-key-revoked', $webhook, actor: auth('tenant-api')->user());
            }

            return $webhook;
        });
    }

    public function sendTestForTenant(int $tenantId, int|string $id, ?string $event = null): ?TenantWebhookDelivery
    {
        $webhook = $this->findForTenant($tenantId, $id);
        if (! $webhook) {
            return null;
        }

        return DB::transaction(function () use ($tenantId, $webhook, $event): ?TenantWebhookDelivery {
            app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.webhooks.create');

            return $this->dispatcher->dispatchToWebhook(
                (int) $webhook->id,
                'webhook.test',
                WebhookEventCatalog::testData($event),
                $tenantId,
                'test:'.bin2hex(random_bytes(16)),
                now(),
            );
        });
    }

    public function listDeliveriesForTenant(int $tenantId, int $webhookId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        abort_unless($this->findForTenant($tenantId, $webhookId), 404);

        return $this->deliveries->queryForTenant($tenantId, $webhookId, $filters)->paginate(ApiPagination::limit($perPage));
    }

    public function findDeliveryForTenant(int $tenantId, int $webhookId, int|string $id): ?TenantWebhookDelivery
    {
        if (! $this->findForTenant($tenantId, $webhookId)) {
            return null;
        }

        return $this->deliveries->findForTenant($tenantId, $webhookId, $id);
    }

    public function retryForTenant(int $tenantId, int $webhookId, int|string $id, object $actor, ?string $idempotencyKey = null): ?TenantWebhookDelivery
    {
        $found = $this->findDeliveryForTenant($tenantId, $webhookId, $id);
        if ($found === null) {
            return null;
        }

        return DB::transaction(function () use ($found, $tenantId, $webhookId, $actor, $idempotencyKey): ?TenantWebhookDelivery {
            $delivery = $this->deliveries->findLockedForRecovery($tenantId, (int) $found->id);
            if ($delivery === null) {
                return null;
            }
            $requests = $this->replayRequests->forDelivery($tenantId, (int) $delivery->id);
            $hash = filled($idempotencyKey) ? hash('sha256', $idempotencyKey) : null;
            $request = $hash === null ? null : (clone $requests)->where('idempotency_hash', $hash)->first();
            if ($request !== null) {
                return $delivery->setRelation('latestReplayRequest', $request);
            }

            $pending = (clone $requests)->where('status', TenantWebhookDeliveryStatus::PENDING->value)->first();
            if ($pending !== null) {
                abort_if($hash !== null, 409, __('webhook::app.errors.replay-pending'));

                return $delivery->setRelation('latestReplayRequest', $pending);
            }
            abort_if($delivery->isReplayExpired(), 409, __('webhook::app.errors.replay-expired'));
            $webhook = $this->webhooks->queryForTenant($tenantId)->whereKey($webhookId)->lockForUpdate()->first();
            abort_unless($delivery->canReplayTo($webhook), 409, __('webhook::app.errors.replay-unavailable'));
            $request = $this->replayRequests->recordReplay([
                'tenant_id' => $tenantId,
                'tenant_webhook_delivery_id' => (int) $delivery->id,
                'public_id' => (string) Str::uuid(),
                'idempotency_hash' => $hash,
                'status' => TenantWebhookDeliveryStatus::PENDING,
                'requested_by_type' => $actor->getMorphClass(),
                'requested_by_id' => (int) $actor->getKey(),
                'next_dispatch_at' => now()->addSeconds(WebhookEventCatalog::DISPATCH_LEASE_SECONDS),
            ]);
            app(AuditLogServiceInterface::class)->recordTransactional($tenantId, 'webhook.replay-requested', $delivery, [
                'replay_id' => $request->public_id,
                'webhook_id' => $webhookId,
            ], $actor);
            DB::afterCommit(function () use ($delivery, $tenantId, $request): void {
                try {
                    DeliverWebhookJob::dispatch((int) $delivery->id, $tenantId, WebhookAttemptTrigger::MANUAL->value, replayRequestId: (int) $request->id);
                } catch (Throwable $error) {
                    Log::warning('Webhook replay enqueue failed.', ['tenant_id' => $tenantId, 'replay_request_id' => $request->id, 'exception' => $error::class]);
                }
            });

            return $delivery->setRelation('latestReplayRequest', $request);
        });
    }

    public function listForAdmin(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->webhooks->queryForAdmin($filters)->paginate(ApiPagination::limit($perPage));
    }

    public function reconcileForTenant(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return $this->deliveries->reconciliationForTenant($tenantId)->paginate(ApiPagination::limit($perPage));
    }

    public function eventCatalog(): array
    {
        return WebhookEventCatalog::metadata();
    }

    public function metricsForTenant(int $tenantId, int $webhookId): array
    {
        abort_unless($this->findForTenant($tenantId, $webhookId), 404);

        return $this->deliveries->metrics($tenantId, $webhookId);
    }

    public function metricsForAdmin(?int $tenantId): array
    {
        return $this->deliveries->metrics($tenantId);
    }

    public function listDeliveriesForAdmin(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->deliveries->queryForAdmin($filters)->paginate(ApiPagination::limit($perPage));
    }

    public function findDeliveryForAdmin(int $webhookId, int|string $id): ?TenantWebhookDelivery
    {
        return $this->deliveries->findForAdmin($webhookId, $id);
    }

    public function blockForAdmin(int|string $id, object $actor, string $reason): ?TenantWebhook
    {
        return DB::transaction(function () use ($id, $actor, $reason): ?TenantWebhook {
            $webhook = $this->webhooks->findForAdmin($id, lock: true);
            if (! $webhook) {
                return null;
            }
            $this->webhooks->updateEndpoint($webhook, [
                'is_active' => 0,
                'destination_generation' => $webhook->destination_generation + 1,
                'verified_generation' => $webhook->verified_generation === $webhook->destination_generation
                    ? $webhook->destination_generation + 1 : null,
                'blocked_at' => now(),
                'blocked_by_admin_id' => (int) $actor->getKey(),
                'block_reason' => $reason,
            ]);

            return $webhook->fresh();
        });
    }

    public function unblockForAdmin(int|string $id): ?TenantWebhook
    {
        $webhook = $this->webhooks->findForAdmin($id);
        if (! $webhook) {
            return null;
        }
        $this->webhooks->updateEndpoint($webhook, ['blocked_at' => null, 'blocked_by_admin_id' => null, 'block_reason' => null]);

        return $webhook->fresh();
    }

    private function newSecret(): string
    {
        return bin2hex(random_bytes(32));
    }
}
