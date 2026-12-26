<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Services;

use DateTimeImmutable;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Webhook\App\Contracts\TenantWebhookDeliveryRepositoryInterface;
use Modules\Webhook\App\Contracts\TenantWebhookReplayRequestRepositoryInterface;
use Modules\Webhook\App\Contracts\TenantWebhookRepositoryInterface;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Enums\WebhookAttemptTrigger;
use Modules\Webhook\App\Exceptions\UnsafeWebhookUrlException;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Models\TenantWebhookDeliveryAttempt;
use Modules\Webhook\App\Notifications\WebhookDeliveryExhaustedNotification;
use Modules\Webhook\App\Support\WebhookEventCatalog;
use Modules\Webhook\App\Support\WebhookSignatures;

final class WebhookDeliveryService
{
    public function __construct(
        private readonly TenantWebhookRepositoryInterface $webhooks,

        private readonly SubscriberUrlValidator $urlValidator,
        private readonly TenantWebhookDeliveryRepositoryInterface $deliveries,
        private readonly TenantWebhookReplayRequestRepositoryInterface $replayRequests,
    ) {}

    public function deliver(int $deliveryId, WebhookAttemptTrigger $trigger = WebhookAttemptTrigger::AUTOMATIC, ?string $actorType = null, ?int $actorId = null, ?int $replayRequestId = null, ?int $tenantId = null): void
    {
        $reserved = DB::transaction(function () use ($deliveryId, $trigger, $actorType, $actorId, $replayRequestId, $tenantId): ?array {
            /** @var TenantWebhookDelivery|null $delivery */
            $delivery = $this->deliveries->lockForDispatch($deliveryId, $tenantId);
            if (! $delivery) {
                return null;
            }
            $request = $replayRequestId === null ? null : $this->replayRequests
                ->forDelivery((int) $delivery->tenant_id, (int) $delivery->id)->lockForUpdate()->find($replayRequestId);
            if ($replayRequestId !== null && $request?->status !== TenantWebhookDeliveryStatus::PENDING) {
                return null;
            }
            if ($delivery->status === TenantWebhookDeliveryStatus::CANCELLED) {
                $this->replayRequests->transition($request, ['status' => TenantWebhookDeliveryStatus::CANCELLED, 'next_dispatch_at' => null]);

                return null;
            }

            if ($trigger === WebhookAttemptTrigger::MANUAL && $delivery->isReplayExpired()) {
                $this->replayRequests->transition($request, ['status' => TenantWebhookDeliveryStatus::CANCELLED, 'next_dispatch_at' => null, 'error' => 'Replay window expired.']);

                return null;
            }
            $webhook = $this->deliveries->lockEndpoint($delivery);
            if (! $webhook || ! ($trigger === WebhookAttemptTrigger::TEST ? $webhook->canRunTest() : $webhook->isDeliverable()) || ! $delivery->targets($webhook)) {
                $this->replayRequests->transition($request, ['status' => TenantWebhookDeliveryStatus::CANCELLED, 'next_dispatch_at' => null, 'error' => 'Endpoint unavailable or destination changed.']);
                if (in_array($delivery->status, [TenantWebhookDeliveryStatus::PENDING, TenantWebhookDeliveryStatus::FAILED], true)) {
                    $this->deliveries->transition($delivery, [
                        'status' => TenantWebhookDeliveryStatus::CANCELLED,
                        'next_retry_at' => null,
                        'cancellation_reason' => match (true) {
                            $delivery->destination_generation === null => 'legacy_destination_unknown',
                            $webhook && ! $delivery->targets($webhook) => 'destination_changed',
                            default => 'endpoint_unavailable',
                        },
                    ]);
                }

                return null;
            }

            if (! $this->publicationStillCurrent($delivery)) {
                $this->replayRequests->transition($request, ['status' => TenantWebhookDeliveryStatus::CANCELLED, 'next_dispatch_at' => null, 'error' => 'Review publication superseded.']);
                if ($delivery->status !== TenantWebhookDeliveryStatus::DELIVERED) {
                    $this->deliveries->transition($delivery, [
                        'status' => TenantWebhookDeliveryStatus::CANCELLED,
                        'next_retry_at' => null,
                        'cancellation_reason' => 'review_publication_superseded',
                    ]);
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

            $attemptNumber = $this->deliveries->nextAttemptNumber($delivery);
            if ($trigger === WebhookAttemptTrigger::AUTOMATIC) {
                $delivery->attempt_count = (int) $delivery->attempt_count + 1;
            } elseif ($trigger === WebhookAttemptTrigger::MANUAL) {
                $delivery->manual_replay_count = (int) $delivery->manual_replay_count + 1;
            }
            $delivery->first_attempted_at ??= now();
            if ($trigger !== WebhookAttemptTrigger::MANUAL) {
                $delivery->next_retry_at = null;
            }
            $this->replayRequests->transition($request, ['next_dispatch_at' => null]);
            $attempt = $this->deliveries->reserveAttempt($delivery, [
                'attempt_number' => $attemptNumber,
                'trigger' => $trigger,
                'requested_by_type' => $request?->requested_by_type ?? $actorType,
                'requested_by_id' => $request?->requested_by_id ?? $actorId,
                'replay_request_id' => $request?->id,
                'started_at' => now(),
            ]);

            return [$delivery->setRelation('webhook', $webhook), $attempt];
        });

        if ($reserved === null) {
            return;
        }

        /** @var TenantWebhookDelivery $delivery */
        /** @var TenantWebhookDeliveryAttempt $attempt */
        [$delivery, $attempt] = $reserved;

        try {
            $destination = $this->urlValidator->resolvePinnedDestination((string) $delivery->webhook->url);
            $current = $delivery->webhook()->where('tenant_id', $delivery->tenant_id)->first();
            if (! $current || ! ($trigger === WebhookAttemptTrigger::TEST ? $current->canRunTest() : $current->isDeliverable()) || ! $delivery->targets($current)) {
                $this->cancelBeforeSend($delivery, $attempt);

                return;
            }
            $signedAt = now();
            $this->deliveries->completeAttempt($attempt, [
                'destination_origin' => 'https://'.$destination['host'],
                'signed_at' => $signedAt,
                'signing_key_version' => $current->secret_version,
            ]);
            $signatures = WebhookSignatures::headers($current, $delivery, $signedAt);

            $responseBytes = 0;
            $sink = FnStream::decorate(Utils::streamFor(''), ['write' => function (string $chunk) use (&$responseBytes): int {
                $size = strlen($chunk);
                $responseBytes = min($responseBytes + $size, 4294967295);

                return $size;
            }]);
            $requestStarted = hrtime(true);
            $response = Http::withOptions([
                'allow_redirects' => false,
                'proxy' => '',
                'curl' => $destination['curl'] + [CURLOPT_PROXY => ''],
                'sink' => $sink,
            ])->setHandler(new CurlHandler)
                ->connectTimeout((int) config('webhook.connect_timeout_seconds', 5))
                ->timeout((int) config('webhook.timeout_seconds', 15))->withHeaders([
                    'User-Agent' => 'Wardlin-Webhooks/1',
                    'X-Webhook-Event' => (string) $delivery->event_type,
                    'X-Webhook-Delivery-ID' => (string) $delivery->public_id,
                ] + $signatures)->withBody((string) $delivery->payload_body, 'application/json')->post((string) $delivery->webhook->url);

            $this->deliveries->completeAttempt($attempt, [
                'duration_ms' => (int) round((hrtime(true) - $requestStarted) / 1_000_000),
                'response_size' => $responseBytes,
            ]);
        } catch (UnsafeWebhookUrlException) {
            $this->markFailed($delivery, $attempt, $trigger, null, 'unsafe_destination', 'Destination could not be resolved safely.');

            return;
        } catch (ConnectionException) {
            if (isset($requestStarted)) {
                $this->deliveries->completeAttempt($attempt, ['duration_ms' => (int) round((hrtime(true) - $requestStarted) / 1_000_000)]);
            }
            $this->markFailed($delivery, $attempt, $trigger, null, 'connection_failure', 'Connection failed or timed out.');

            return;
        }

        if ($response->successful()) {
            $this->markDelivered($delivery, $attempt, $response->status());

            return;
        }

        $retryAfter = in_array($response->status(), [429, 503], true) ? $this->retryAfter($response->header('Retry-After')) : 0;
        $this->markFailed($delivery, $attempt, $trigger, $response->status(), 'http_error', 'Non-2xx response.', $retryAfter);
    }

    private function cancelBeforeSend(TenantWebhookDelivery $delivery, TenantWebhookDeliveryAttempt $attempt): void
    {
        DB::transaction(function () use ($delivery, $attempt): void {
            $current = $this->deliveries->lockCurrentAttemptForCompletion((int) $delivery->tenant_id, (int) $delivery->id, (int) $attempt->id);
            if ($current === null) {
                return;
            }
            [$delivery, $attempt] = $current;
            $this->deliveries->completeAttempt($attempt, ['completed_at' => now(), 'error' => 'Endpoint became unavailable before send.']);
            $this->replayRequests->completeForAttempt((int) $delivery->tenant_id, (int) $delivery->id, $attempt->replay_request_id, ['status' => TenantWebhookDeliveryStatus::CANCELLED->value, 'error' => 'Endpoint became unavailable before send.']);
            if (in_array($delivery->status, [TenantWebhookDeliveryStatus::PENDING, TenantWebhookDeliveryStatus::FAILED], true)) {
                $this->deliveries->transition($delivery, [
                    'status' => TenantWebhookDeliveryStatus::CANCELLED,
                    'next_retry_at' => null,
                    'cancellation_reason' => 'endpoint_unavailable',
                ]);
            }
        });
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
        $revision = $this->deliveries->approvedRevision((int) $delivery->tenant_id, (int) ($payload['product_id'] ?? 0), (int) ($payload['review_id'] ?? 0));

        return $revision !== null && $revision === (int) ($payload['revision'] ?? 0);
    }

    private function markDelivered(TenantWebhookDelivery $delivery, TenantWebhookDeliveryAttempt $attempt, int $status): void
    {
        DB::transaction(function () use ($delivery, $attempt, $status): void {
            $current = $this->deliveries->lockCurrentAttemptForCompletion((int) $delivery->tenant_id, (int) $delivery->id, (int) $attempt->id);
            if ($current === null) {
                return;
            }
            [$delivery, $attempt] = $current;
            $this->deliveries->completeAttempt($attempt, ['http_status_code' => $status, 'completed_at' => now()]);
            $this->replayRequests->completeForAttempt((int) $delivery->tenant_id, (int) $delivery->id, $attempt->replay_request_id, ['status' => TenantWebhookDeliveryStatus::DELIVERED->value]);
            if ($delivery->status === TenantWebhookDeliveryStatus::CANCELLED) {
                return;
            }
            $this->deliveries->transition($delivery, [
                'status' => TenantWebhookDeliveryStatus::DELIVERED,
                'http_status_code' => $status,
                'response_body' => null,
                'last_error' => null,
                'next_retry_at' => null,
                'delivered_at' => $delivery->delivered_at ?? now(),
                'exhausted_at' => null,
            ]);
            if ($attempt->trigger === WebhookAttemptTrigger::TEST) {
                $delivery->webhook()->where('tenant_id', $delivery->tenant_id)
                    ->where('destination_generation', $delivery->destination_generation)
                    ->whereNull('removed_at')->whereNull('blocked_at')
                    ->update(['verified_generation' => $delivery->destination_generation, 'verified_at' => now()]);

                return;
            }
            if ($attempt->trigger !== WebhookAttemptTrigger::AUTOMATIC) {
                return;
            }
            $delivery->webhook()->where('tenant_id', $delivery->tenant_id)
                ->where('destination_generation', $delivery->destination_generation)
                ->where('is_active', 1)->whereNull('blocked_at')->update([
                    'failure_started_at' => null,
                    'consecutive_failures' => 0,
                    'disabled_at' => null,
                    'last_triggered_at' => now(),
                    'last_status_code' => $status,
                ]);
        });
    }

    private function markFailed(TenantWebhookDelivery $delivery, TenantWebhookDeliveryAttempt $attempt, WebhookAttemptTrigger $trigger, ?int $status, string $failureCode, string $error, int $retryAfter = 0): void
    {
        $recorded = DB::transaction(function () use ($delivery, $attempt, $trigger, $status, $failureCode, $error, $retryAfter): bool {
            $current = $this->deliveries->lockCurrentAttemptForCompletion((int) $delivery->tenant_id, (int) $delivery->id, (int) $attempt->id);
            if ($current === null) {
                return false;
            }
            [$delivery, $attempt] = $current;
            $this->deliveries->completeAttempt($attempt, [
                'http_status_code' => $status,
                'failure_code' => $failureCode,
                'error' => $error,
                'completed_at' => now(),
            ]);
            if ($trigger === WebhookAttemptTrigger::MANUAL) {
                $this->replayRequests->completeForAttempt((int) $delivery->tenant_id, (int) $delivery->id, $attempt->replay_request_id, ['status' => TenantWebhookDeliveryStatus::FAILED->value, 'error' => $error]);

                return true;
            }
            if ($delivery->status === TenantWebhookDeliveryStatus::CANCELLED) {
                return false;
            }

            $exhausted = $trigger === WebhookAttemptTrigger::AUTOMATIC
                && (int) $delivery->attempt_count >= WebhookEventCatalog::MAX_AUTOMATIC_ATTEMPTS;
            $nextRetryAt = $trigger === WebhookAttemptTrigger::AUTOMATIC && ! $exhausted
                ? now()->addSeconds(max($retryAfter, $this->jitteredDelay((int) $delivery->attempt_count)))
                : null;

            $this->deliveries->transition($delivery, [
                'status' => $exhausted ? TenantWebhookDeliveryStatus::EXHAUSTED : TenantWebhookDeliveryStatus::FAILED,
                'http_status_code' => $status,
                'response_body' => null,
                'last_error' => $error,
                'next_retry_at' => $nextRetryAt,
                'exhausted_at' => $exhausted ? now() : null,
            ]);

            if ($exhausted) {
                WebhookDeliveryExhaustedNotification::record($delivery);
            }
            if ($trigger !== WebhookAttemptTrigger::AUTOMATIC) {
                return true;
            }
            $webhook = $this->deliveries->lockEndpoint($delivery);
            if ($webhook?->isDeliverable() && $delivery->targets($webhook)) {
                $this->webhooks->updateEndpoint($webhook, [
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

    private function retryAfter(string $header): int
    {
        $header = trim($header);
        if ($header === '' || preg_match('/[^ -~]/', $header)) {
            return 0;
        }
        if (ctype_digit($header)) {
            return min(3600, (int) $header);
        }
        $date = DateTimeImmutable::createFromFormat(DATE_RFC7231, $header, new \DateTimeZone('UTC'));

        return $date === false ? 0 : max(0, min(3600, $date->getTimestamp() - now()->getTimestamp()));
    }

    private function jitteredDelay(int $automaticAttemptCount): int
    {
        $base = WebhookEventCatalog::RETRY_DELAYS_SECONDS[max(0, min($automaticAttemptCount - 1, 4))];
        $jitter = max(1, (int) floor($base * 0.1));

        return $base + random_int(-$jitter, $jitter);
    }
}
