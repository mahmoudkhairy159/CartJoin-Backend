<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Webhook\App\Contracts\WebhookDispatcherServiceInterface;
use Modules\Webhook\App\Contracts\WebhookServiceInterface;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Jobs\DeliverWebhookJob;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Repositories\TenantWebhookDeliveryRepository;
use Modules\Webhook\App\Repositories\TenantWebhookRepository;

final class WebhookService implements WebhookServiceInterface
{
    public function __construct(
        private readonly TenantWebhookRepository $webhooks,
        private readonly TenantWebhookDeliveryRepository $deliveries,
        private readonly SubscriberUrlValidator $urlValidator,
        private readonly WebhookDispatcherServiceInterface $dispatcher,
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
            $webhook = $this->webhooks->create([
                'tenant_id' => $tenantId,
                'url' => $data['url'],
                'secret' => $secret,
                'events' => $events,
                'is_active' => (int) ($data['is_active'] ?? 1),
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
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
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
            $webhook->update($data);

            return $webhook->fresh();
        });
    }

    public function deleteForTenant(int $tenantId, int|string $id): bool
    {
        $webhook = $this->findForTenant($tenantId, $id);

        return $webhook
            ? DB::transaction(fn (): bool => (bool) $webhook->delete())
            : false;
    }

    public function rotateSecretForTenant(int $tenantId, int|string $id): ?array
    {
        $webhook = $this->findForTenant($tenantId, $id);
        if (! $webhook) {
            return null;
        }
        $secret = $this->newSecret();
        $webhook->update(['secret' => $secret, 'secret_last_rotated_at' => now()]);

        return ['webhook' => $webhook->fresh(), 'secret' => $secret];
    }

    public function sendTestForTenant(int $tenantId, int|string $id): ?TenantWebhookDelivery
    {
        $webhook = $this->findForTenant($tenantId, $id);
        if (! $webhook) {
            return null;
        }

        return DB::transaction(function () use ($tenantId, $webhook): ?TenantWebhookDelivery {
            app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.webhooks.create');

            return $this->dispatcher->dispatchToWebhook(
                (int) $webhook->id,
                'webhook.test',
                ['message' => 'Webhook test delivery.'],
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

    public function retryForTenant(int $tenantId, int $webhookId, int|string $id, object $actor): ?TenantWebhookDelivery
    {
        $delivery = $this->findDeliveryForTenant($tenantId, $webhookId, $id);
        if (! $delivery
            || $delivery->isRetiredReviewPublication()
            || ! in_array($delivery->status, [
                TenantWebhookDeliveryStatus::FAILED,
                TenantWebhookDeliveryStatus::EXHAUSTED,
                TenantWebhookDeliveryStatus::DELIVERED,
            ], true)
            || ! $delivery->webhook?->isDeliverable()) {
            return null;
        }
        DeliverWebhookJob::dispatch(
            (int) $delivery->id,
            $tenantId,
            WebhookAttemptTrigger::MANUAL->value,
            $actor->getMorphClass(),
            (int) $actor->getKey(),
        )->onQueue('default');

        return $delivery;
    }

    public function listForAdmin(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->webhooks->queryForAdmin($filters)->paginate(ApiPagination::limit($perPage));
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
        $webhook = $this->webhooks->findForAdmin($id);
        if (! $webhook) {
            return null;
        }
        $webhook->update([
            'is_active' => 0,
            'blocked_at' => now(),
            'blocked_by_admin_id' => (int) $actor->getKey(),
            'block_reason' => $reason,
        ]);

        return $webhook->fresh();
    }

    public function unblockForAdmin(int|string $id): ?TenantWebhook
    {
        $webhook = $this->webhooks->findForAdmin($id);
        if (! $webhook) {
            return null;
        }
        $webhook->update(['blocked_at' => null, 'blocked_by_admin_id' => null, 'block_reason' => null]);

        return $webhook->fresh();
    }

    private function newSecret(): string
    {
        return bin2hex(random_bytes(32));
    }
}
