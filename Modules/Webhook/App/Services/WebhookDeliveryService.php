<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Models\TenantWebhookDeliveryAttempt;
use Modules\Webhook\App\Repositories\TenantWebhookDeliveryRepository;
use Modules\Webhook\App\Support\WebhookEventCatalog;
use Throwable;

final class WebhookDeliveryService
{
    public function __construct(
        private readonly SubscriberUrlValidator $urlValidator,
        private readonly TenantWebhookDeliveryRepository $deliveries,
    ) {}

    public function deliver(int $deliveryId, WebhookAttemptTrigger $trigger = WebhookAttemptTrigger::AUTOMATIC, ?string $actorType = null, ?int $actorId = null): void
    {
        $reserved = DB::transaction(function () use ($deliveryId, $trigger, $actorType, $actorId): ?array {
            /** @var TenantWebhookDelivery|null $delivery */
            $delivery = TenantWebhookDelivery::query()->with('webhook')->lockForUpdate()->find($deliveryId);
            if (! $delivery || ! $delivery->webhook || ! $delivery->webhook->isDeliverable()) {
                $delivery?->update(['status' => TenantWebhookDeliveryStatus::CANCELLED, 'next_retry_at' => null]);

                return null;
            }

            if (! $this->publicationStillCurrent($delivery)) {
                if ($delivery->status !== TenantWebhookDeliveryStatus::DELIVERED) {
                    $delivery->update(['status' => TenantWebhookDeliveryStatus::CANCELLED, 'next_retry_at' => null]);
                }

                return null;
            }

            if ($trigger === WebhookAttemptTrigger::AUTOMATIC
                && $delivery->status !== TenantWebhookDeliveryStatus::PENDING) {
                return null;
            }

            if ($trigger === WebhookAttemptTrigger::TEST
                && $delivery->status !== TenantWebhookDeliveryStatus::PENDING) {
                return null;
            }

            if ($trigger === WebhookAttemptTrigger::AUTOMATIC
                && (int) $delivery->attempt_count >= WebhookEventCatalog::MAX_AUTOMATIC_ATTEMPTS) {
                return null;
            }

            if ($this->deliveries->hasOpenAttempt((int) $delivery->tenant_id, (int) $delivery->id)) {
                return null;
            }

            $attemptNumber = (int) $delivery->attempts()->max('attempt_number') + 1;
            if ($trigger === WebhookAttemptTrigger::AUTOMATIC) {
                $delivery->attempt_count = (int) $delivery->attempt_count + 1;
            } else {
                $delivery->manual_replay_count = (int) $delivery->manual_replay_count + 1;
            }
            $delivery->first_attempted_at ??= now();
            $delivery->next_retry_at = null;
            $delivery->save();

            $attempt = $delivery->attempts()->create([
                'tenant_id' => (int) $delivery->tenant_id,
                'attempt_number' => $attemptNumber,
                'trigger' => $trigger,
                'requested_by_type' => $actorType,
                'requested_by_id' => $actorId,
                'started_at' => now(),
            ]);

            return [$delivery->fresh('webhook'), $attempt];
        });

        if ($reserved === null) {
            return;
        }

        /** @var TenantWebhookDelivery $delivery */
        /** @var TenantWebhookDeliveryAttempt $attempt */
        [$delivery, $attempt] = $reserved;

        try {
            $destination = $this->urlValidator->resolvePinnedDestination((string) $delivery->webhook->url);
            $signature = hash_hmac(
                'sha256',
                (string) $delivery->signature_timestamp.'.'.(string) $delivery->payload_body,
                (string) $delivery->webhook->secret,
            );

            $response = Http::withOptions([
                'allow_redirects' => false,
                'curl' => $destination['curl'],
            ])->connectTimeout(5)->timeout(15)->withHeaders([
                'User-Agent' => 'Wardlin-Webhooks/1',
                'X-Webhook-Event' => (string) $delivery->event_type,
                'X-Webhook-Delivery-ID' => (string) $delivery->public_id,
                'X-Webhook-Timestamp' => (string) $delivery->signature_timestamp,
                'X-Webhook-Signature' => $signature,
            ])->withBody((string) $delivery->payload_body, 'application/json')->post((string) $delivery->webhook->url);

            $body = mb_substr($response->body(), 0, WebhookEventCatalog::RESPONSE_BODY_LIMIT);
            if ($response->successful()) {
                $this->markDelivered($delivery, $attempt, $response->status(), $body);

                return;
            }

            $this->markFailed($delivery, $attempt, $trigger, $response->status(), $body, 'Non-2xx response.');
        } catch (Throwable $exception) {
            $this->markFailed($delivery, $attempt, $trigger, null, null, $this->safeError($exception));
        }
    }

    private function publicationStillCurrent(TenantWebhookDelivery $delivery): bool
    {
        if ($delivery->event_type !== WebhookEventCatalog::REVIEW_PUBLISHED) {
            return true;
        }
        if ($delivery->isRetiredReviewPublication()) {
            return false;
        }

        $payload = $delivery->payload ?? [];
        $review = Review::query()->where('tenant_id', $delivery->tenant_id)
            ->where('product_id', (int) ($payload['product_id'] ?? 0))
            ->where('status', ReviewStatus::APPROVED->value)
            ->find((int) ($payload['review_id'] ?? 0));

        return $review !== null && (int) ($review->revision ?? 1) === (int) ($payload['revision'] ?? 0);
    }

    private function markDelivered(TenantWebhookDelivery $delivery, TenantWebhookDeliveryAttempt $attempt, int $status, string $body): void
    {
        DB::transaction(function () use ($delivery, $attempt, $status, $body): void {
            $current = $this->deliveries->lockCurrentAttemptForCompletion((int) $delivery->tenant_id, (int) $delivery->id, (int) $attempt->id);
            if ($current === null) {
                return;
            }
            [$delivery, $attempt] = $current;
            $attempt->update(['http_status_code' => $status, 'response_body' => $body, 'completed_at' => now()]);
            if ($delivery->status === TenantWebhookDeliveryStatus::CANCELLED) {
                return;
            }
            $delivery->update([
                'status' => TenantWebhookDeliveryStatus::DELIVERED,
                'http_status_code' => $status,
                'response_body' => $body,
                'last_error' => null,
                'next_retry_at' => null,
                'delivered_at' => now(),
                'exhausted_at' => null,
            ]);
            $delivery->webhook()->update([
                'failure_started_at' => null,
                'consecutive_failures' => 0,
                'disabled_at' => null,
                'last_triggered_at' => now(),
                'last_status_code' => $status,
            ]);
        });
    }

    private function markFailed(TenantWebhookDelivery $delivery, TenantWebhookDeliveryAttempt $attempt, WebhookAttemptTrigger $trigger, ?int $status, ?string $body, string $error): void
    {
        $recorded = DB::transaction(function () use ($delivery, $attempt, $trigger, $status, $body, $error): bool {
            $current = $this->deliveries->lockCurrentAttemptForCompletion((int) $delivery->tenant_id, (int) $delivery->id, (int) $attempt->id);
            if ($current === null) {
                return false;
            }
            [$delivery, $attempt] = $current;
            $attempt->update([
                'http_status_code' => $status,
                'response_body' => $body,
                'error' => $error,
                'completed_at' => now(),
            ]);
            if ($delivery->status === TenantWebhookDeliveryStatus::CANCELLED) {
                return false;
            }

            $exhausted = $trigger === WebhookAttemptTrigger::AUTOMATIC
                && (int) $delivery->attempt_count >= WebhookEventCatalog::MAX_AUTOMATIC_ATTEMPTS;
            $nextRetryAt = $trigger === WebhookAttemptTrigger::AUTOMATIC && ! $exhausted
                ? now()->addSeconds($this->jitteredDelay((int) $delivery->attempt_count))
                : null;

            $delivery->update([
                'status' => $exhausted ? TenantWebhookDeliveryStatus::EXHAUSTED : TenantWebhookDeliveryStatus::FAILED,
                'http_status_code' => $status,
                'response_body' => $body,
                'last_error' => $error,
                'next_retry_at' => $nextRetryAt,
                'exhausted_at' => $exhausted ? now() : null,
            ]);

            $webhook = $delivery->webhook()->lockForUpdate()->first();
            if ($webhook) {
                $webhook->update([
                    'failure_started_at' => $webhook->failure_started_at ?? now(),
                    'consecutive_failures' => (int) $webhook->consecutive_failures + 1,
                    'last_triggered_at' => now(),
                    'last_status_code' => $status,
                ]);
            }

            return true;
        });

        if (! $recorded) {
            return;
        }

        Log::warning('Outbound webhook delivery failed.', [
            'tenant_id' => $delivery->tenant_id,
            'delivery_id' => $delivery->public_id,
            'attempt_count' => $delivery->attempt_count,
            'error' => $error,
        ]);
    }

    private function jitteredDelay(int $automaticAttemptCount): int
    {
        $base = WebhookEventCatalog::RETRY_DELAYS_SECONDS[max(0, min($automaticAttemptCount - 1, 4))];
        $jitter = max(1, (int) floor($base * 0.1));

        return $base + random_int(-$jitter, $jitter);
    }

    private function safeError(Throwable $exception): string
    {
        $message = preg_replace('~https?://[^\s]+~i', '[redacted-url]', $exception->getMessage()) ?? '';
        $message = preg_replace('/[\r\n\t]+/', ' ', $message) ?? '';

        return mb_substr($exception::class.': '.$message, 0, 1000);
    }
}
