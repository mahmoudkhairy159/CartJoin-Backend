<?php

declare(strict_types=1);

namespace Modules\Notification\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Notification\App\Contracts\NotificationDriverInterface;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Repositories\NotificationRepository;
use Modules\Notification\App\Services\Drivers\DatabaseDriver;
use Modules\Notification\App\Services\Drivers\EmailDriver;
use Modules\Notification\App\Services\Drivers\FcmDriver;
use Modules\Notification\App\Services\Drivers\SmsDriver;

class SendNotificationJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The maximum number of seconds the job can run before timing out.
     */
    public int $timeout = 120;

    /**
     * The maximum number of unhandled exceptions to allow before failing.
     */
    public int $maxExceptions = 3;

    /**
     * Indicates if the job should be encrypted.
     */
    public bool $shouldBeEncrypted = false;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $channel,
        public string|array $to,
        public string $title,
        public string $message,
        public array $data = [],
        public ?int $notificationId = null,
        public ?int $priority = null, // Higher number = higher priority
        public bool $rateLimited = true, // Whether to apply rate limiting
        public ?string $rateLimitKey = null // Custom rate limit key
    ) {
        $this->onQueue($this->getQueueName());
    }

    /**
     * Per-attempt retry delays, in seconds.
     *
     * Laravel calls this at release time (not at construction), which is what
     * makes the backoff genuinely exponential — the previous `public $backoff`
     * property was computed in the constructor, where attempts() is always 0,
     * so every retry was released with a 0-second delay.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [2, 4, 8];
    }

    /**
     * Get the queue name based on priority and channel
     */
    protected function getQueueName(): string
    {
        // Try multiple possible config keys
        $baseQueue = config('notification.queue')
            ?? config('notification.config.queue')
            ?? 'notifications';

        // Use priority-based queue if priority is set
        if ($this->priority !== null) {
            if ($this->priority >= 8) {
                return "{$baseQueue}-high";
            } elseif ($this->priority >= 5) {
                return "{$baseQueue}-normal";
            } else {
                return "{$baseQueue}-low";
            }
        }

        // Use channel-based queue for better organization
        $channelQueues = config('notification.channel_queues')
            ?? config('notification.config.channel_queues')
            ?? [];

        if (isset($channelQueues[$this->channel])) {
            return $channelQueues[$this->channel];
        }

        return $baseQueue;
    }

    /**
     * Exponential delay (2s, 4s, 8s, …) for the manual release() calls below.
     * Floored at 2s so a rate-limited or circuit-broken job can never be
     * re-released with a 0-second delay and spin the worker.
     */
    protected function calculateBackoff(): int
    {
        return (int) pow(2, max(1, $this->attempts()));
    }

    /**
     * Determine the time at which the job should timeout.
     */
    public function retryUntil(): \DateTime
    {
        return Carbon::now()->addMinutes(30)->toDateTime();
    }

    /**
     * Execute the job.
     */
    public function handle(NotificationRepository $repository): void
    {
        $startTime = microtime(true);
        $memoryBefore = memory_get_usage(true);

        try {
            // Resolve title and message from translations based on user's language
            $this->resolveTranslations();

            // Apply rate limiting if enabled
            if ($this->rateLimited && ! $this->checkRateLimit()) {
                $this->release($this->calculateBackoff());

                return;
            }

            // Check circuit breaker for this channel
            if ($this->isCircuitBreakerOpen()) {
                Log::warning("Circuit breaker is open for channel: {$this->channel}", [
                    'notification_id' => $this->notificationId,
                ]);
                $this->release(60); // Wait 1 minute before retry

                return;
            }

            // Try multiple possible config keys (module config can be registered differently)
            $driverClass = config("notification.drivers.{$this->channel}")
                ?? config("notification.config.drivers.{$this->channel}")
                ?? config("notification::config.drivers.{$this->channel}");

            // Fallback to default drivers if config is not found
            if (! $driverClass) {
                $defaultDrivers = [
                    'database' => DatabaseDriver::class,
                    'email' => EmailDriver::class,
                    'sms' => SmsDriver::class,
                    'fcm' => FcmDriver::class,
                ];

                $driverClass = $defaultDrivers[$this->channel] ?? null;
            }

            if (! $driverClass) {
                throw new \Exception("Driver not found for channel: {$this->channel}");
            }

            /** @var NotificationDriverInterface $driver */
            $driver = app($driverClass);

            // For FCM, store original tokens on first attempt and filter successful tokens on retry
            if ($this->channel === 'fcm' && is_array($this->to)) {
                // Store original tokens on first attempt
                if ($this->attempts() === 1 && ! isset($this->data['_original_fcm_tokens'])) {
                    $this->data['_original_fcm_tokens'] = $this->to;
                }

                // On retry, filter out already successful tokens
                if ($this->attempts() > 1) {
                    $successfulTokens = $this->getSuccessfulTokens();
                    $cacheKey = $this->getSuccessfulTokensCacheKey();

                    Log::info('FCM retry: Checking cache for successful tokens', [
                        'notification_id' => $this->notificationId,
                        'cache_key' => $cacheKey,
                        'cached_successful_tokens' => $successfulTokens,
                        'current_tokens_to_retry' => $this->to,
                        'attempt' => $this->attempts(),
                    ]);

                    if (! empty($successfulTokens)) {
                        $beforeFilter = $this->to;
                        $this->to = array_values(array_diff($this->to, $successfulTokens));

                        if (empty($this->to)) {
                            // All tokens already succeeded
                            Log::info('All FCM tokens already succeeded, skipping retry', [
                                'notification_id' => $this->notificationId,
                                'successful_tokens' => $successfulTokens,
                                'attempt' => $this->attempts(),
                            ]);

                            return;
                        }

                        Log::info('FCM retry: Filtered out successful tokens', [
                            'notification_id' => $this->notificationId,
                            'before_filter' => $beforeFilter,
                            'after_filter' => $this->to,
                            'filtered_out' => array_values(array_diff($beforeFilter, $this->to)),
                            'remaining_tokens' => count($this->to),
                            'remaining_token_previews' => array_map(fn ($t) => substr($t, 0, 20).'...', array_slice($this->to, 0, 5)),
                            'already_successful_count' => count($successfulTokens),
                            'attempt' => $this->attempts(),
                        ]);
                    } else {
                        Log::info('FCM retry: No successful tokens in cache, retrying all tokens', [
                            'notification_id' => $this->notificationId,
                            'tokens_to_retry' => $this->to,
                            'attempt' => $this->attempts(),
                        ]);
                    }
                }

                // Log tokens being sent (especially useful for local debugging)
                $tokenPreviews = array_map(fn ($t) => substr($t, 0, 20).'...', array_slice($this->to, 0, 10));
                Log::info('Sending FCM notification to tokens', [
                    'notification_id' => $this->notificationId,
                    'attempt' => $this->attempts(),
                    'tokens_count' => count($this->to),
                    'token_previews' => $tokenPreviews,
                    'all_tokens' => $this->to, // Log all tokens for debugging on local
                ]);
            }

            // Pass notification ID to driver for database channel
            $driverData = array_merge($this->data, [
                'notification_id' => $this->notificationId,
                'attempt' => $this->attempts(),
                'job_id' => $this->job->getJobId(),
            ]);

            // Track metrics before sending
            $this->trackMetrics('attempt', [
                'channel' => $this->channel,
                'notification_id' => $this->notificationId,
            ]);

            $result = $driver->send($this->to, $this->title, $this->message, $driverData);

            // Handle FCM token-level results
            $isFcmTokenLevelResult = $this->channel === 'fcm' && is_array($result);
            $fcmDetailedResult = null;
            $skipThrowForFcmInvalidOnly = false;

            if ($isFcmTokenLevelResult) {
                $fcmDetailedResult = $result; // Store original array result
                $successfulTokens = $result['successful'] ?? [];
                $failedTokens = $result['failed'] ?? [];
                $invalidTokens = $result['invalid'] ?? [];

                // If ANY token succeeded, consider it a success and don't retry
                if (! empty($successfulTokens)) {
                    Log::info('FCM: At least one token succeeded, considering notification successful (no retry)', [
                        'notification_id' => $this->notificationId,
                        'successful_count' => count($successfulTokens),
                        'successful_tokens' => $successfulTokens,
                        'failed_count' => count($failedTokens),
                        'failed_tokens' => $failedTokens,
                        'invalid_count' => count($invalidTokens),
                        'invalid_tokens' => $invalidTokens,
                        'attempt' => $this->attempts(),
                    ]);

                    // Clean up cache if it exists
                    $this->cleanupSuccessfulTokens();

                    // Consider it successful - no retry needed
                    $result = true;
                } else {
                    // ALL tokens failed - retry if we have attempts left
                    if (! empty($failedTokens) && $this->attempts() < $this->tries) {
                        Log::info('FCM: All tokens failed, will retry', [
                            'notification_id' => $this->notificationId,
                            'failed_count' => count($failedTokens),
                            'failed_tokens' => $failedTokens,
                            'invalid_count' => count($invalidTokens),
                            'invalid_tokens' => $invalidTokens,
                            'attempt' => $this->attempts(),
                        ]);

                        // Throw exception to trigger retry
                        throw new \Exception('All FCM tokens failed - retrying');
                    }

                    // Final result: failed if no successful tokens
                    $result = false;

                    // Invalid/unregistered tokens are non-retriable; mark as failed without throwing.
                    if (empty($failedTokens) && ! empty($invalidTokens)) {
                        $skipThrowForFcmInvalidOnly = true;
                        Log::warning('FCM: all tokens are invalid/unregistered; marking notification failed without retry', [
                            'notification_id' => $this->notificationId,
                            'invalid_count' => count($invalidTokens),
                            'invalid_tokens' => $invalidTokens,
                            'attempt' => $this->attempts(),
                        ]);
                    }
                }
            }

            // Track success metrics
            $executionTime = microtime(true) - $startTime;
            $memoryUsed = memory_get_usage(true) - $memoryBefore;

            $this->trackMetrics('success', [
                'channel' => $this->channel,
                'notification_id' => $this->notificationId,
                'execution_time' => $executionTime,
                'memory_used' => $memoryUsed,
            ]);

            // Reset circuit breaker on success
            $this->resetCircuitBreaker();

            // Handle broadcast notifications (use pivot table)
            if (isset($this->data['is_broadcast']) && $this->data['is_broadcast'] && $this->notificationId) {
                $notificationUser = NotificationUser::where('system_notification_id', $this->notificationId)
                    ->where('user_id', $this->data['user_id'] ?? null)
                    ->where('user_type', $this->data['user_type'] ?? null)
                    ->where('channel', $this->channel)
                    ->first();

                if ($notificationUser) {
                    $notificationUser->update([
                        'status' => $result ? 'sent' : 'failed',
                        'sent_at' => $result ? now() : null,
                    ]);
                }

                // Update overall notification status based on all recipients
                $this->updateBroadcastStatus($this->notificationId);
            } elseif ($this->notificationId && $this->channel !== 'database') {
                // Single-user notification
                $notification = Notification::find($this->notificationId);
                if ($notification) {
                    $notification->update([
                        'status' => $result ? 'sent' : 'failed',
                        'sent_at' => $result ? now() : null,
                    ]);
                }
            } elseif (! $this->notificationId) {
                // Create notification record if not exists (shouldn't happen, but safety check)
                $repository->create([
                    'user_id' => $this->data['user_id'] ?? null,
                    'user_type' => $this->data['user_type'] ?? null,
                    'channel' => $this->channel,
                    'title' => $this->title,
                    'message' => $this->message,
                    'type' => $this->data['type'] ?? 'custom',
                    'data' => $this->data,
                    'status' => $result ? 'sent' : 'failed',
                    'sent_at' => $result ? now() : null,
                ]);
            }

            if (! $result && ! $skipThrowForFcmInvalidOnly) {
                // Build detailed error message with context
                $recipients = is_array($this->to) ? $this->to : [$this->to];
                $recipientInfo = $this->channel === 'fcm'
                    ? 'Invalid or empty FCM token(s) provided'
                    : 'Invalid recipient(s) provided';

                $errorMessage = "Failed to send notification via {$this->channel}. {$recipientInfo}. ";
                $errorMessage .= 'Recipients: '.json_encode($recipients).'. ';
                $errorMessage .= "Please check the logs for detailed error information from the {$this->channel} driver.";

                throw new \Exception($errorMessage);
            }
        } catch (\Exception $e) {
            $executionTime = microtime(true) - $startTime;

            // Check if this is an FCM retry scenario (all tokens failed)
            $isFcmRetry = $this->channel === 'fcm' &&
                         is_array($this->to) &&
                         (str_contains($e->getMessage(), 'All FCM tokens failed') ||
                          str_contains($e->getMessage(), 'Partial FCM failure'));

            if ($isFcmRetry) {
                // This is expected - log and let it retry
                Log::info('Retrying FCM notification (all tokens failed previously)', [
                    'notification_id' => $this->notificationId,
                    'tokens_to_retry' => $this->to,
                    'tokens_count' => count($this->to),
                    'attempt' => $this->attempts(),
                ]);
            }

            // Categorize error
            $errorCategory = $this->categorizeError($e);

            // Track failure metrics
            $this->trackMetrics('failure', [
                'channel' => $this->channel,
                'notification_id' => $this->notificationId,
                'error' => $e->getMessage(),
                'error_category' => $errorCategory,
                'attempt' => $this->attempts(),
                'execution_time' => $executionTime,
            ]);

            // Log error with context
            Log::error("Notification sending failed: {$e->getMessage()}", [
                'channel' => $this->channel,
                'to' => is_array($this->to) ? $this->to : [$this->to],
                'error' => $e->getMessage(),
                'error_category' => $errorCategory,
                'attempt' => $this->attempts(),
                'max_attempts' => $this->tries,
                'notification_id' => $this->notificationId,
                'trace' => $e->getTraceAsString(),
            ]);

            // Handle circuit breaker for certain error types
            if ($this->shouldOpenCircuitBreaker($errorCategory)) {
                $this->openCircuitBreaker();
            }

            // Update notification status based on retry attempts
            if ($this->attempts() >= $this->tries) {
                // Final attempt failed - mark as failed and cleanup
                $this->markNotificationAsFailed();
                if ($this->channel === 'fcm') {
                    $this->cleanupSuccessfulTokens();
                }
            } else {
                // Will retry - keep as pending but log the attempt
                if ($this->notificationId) {
                    $this->logRetryAttempt();
                }
            }

            // Re-throw to trigger retry mechanism
            throw $e;
        }
    }

    /**
     * Check if rate limit is exceeded
     */
    protected function checkRateLimit(): bool
    {
        $rateLimitKey = $this->rateLimitKey ?? "notification:{$this->channel}";

        // Get rate limits from config (default: 100 per minute per channel)
        $maxAttempts = config("notification.rate_limits.{$this->channel}")
            ?? config("notification.config.rate_limits.{$this->channel}")
            ?? 100;
        $decayMinutes = config("notification.rate_limit_decay.{$this->channel}")
            ?? config("notification.config.rate_limit_decay.{$this->channel}")
            ?? 1;

        return RateLimiter::attempt(
            $rateLimitKey,
            $maxAttempts,
            function () {
                // Rate limit not exceeded
                return true;
            },
            $decayMinutes * 60
        );
    }

    /**
     * Check if circuit breaker is open for this channel
     */
    protected function isCircuitBreakerOpen(): bool
    {
        $circuitKey = "circuit_breaker:notification:{$this->channel}";
        $isOpen = Cache::get($circuitKey, false);

        if ($isOpen) {
            // Check if we should try to close it (half-open state)
            $openedAt = Cache::get("{$circuitKey}:opened_at");
            $timeout = config("notification.circuit_breaker_timeout.{$this->channel}")
                ?? config("notification.config.circuit_breaker_timeout.{$this->channel}")
                ?? 300; // 5 minutes default

            if ($openedAt && (now()->timestamp - $openedAt) > $timeout) {
                // Try to close circuit breaker (half-open state)
                Cache::put("{$circuitKey}:half_open", true, 60);

                return false;
            }
        }

        return $isOpen;
    }

    /**
     * Open circuit breaker for this channel
     */
    protected function openCircuitBreaker(): void
    {
        $circuitKey = "circuit_breaker:notification:{$this->channel}";
        Cache::put($circuitKey, true, 600); // 10 minutes
        Cache::put("{$circuitKey}:opened_at", now()->timestamp, 600);

        Log::warning("Circuit breaker opened for channel: {$this->channel}", [
            'notification_id' => $this->notificationId,
        ]);
    }

    /**
     * Reset circuit breaker on success
     */
    protected function resetCircuitBreaker(): void
    {
        $circuitKey = "circuit_breaker:notification:{$this->channel}";
        Cache::forget($circuitKey);
        Cache::forget("{$circuitKey}:opened_at");
        Cache::forget("{$circuitKey}:half_open");
    }

    /**
     * Categorize error type
     */
    protected function categorizeError(\Exception $e): string
    {
        $message = strtolower($e->getMessage());

        if (str_contains($message, 'timeout') || str_contains($message, 'timed out')) {
            return 'timeout';
        }

        if (str_contains($message, 'rate limit') || str_contains($message, 'too many requests')) {
            return 'rate_limit';
        }

        if (str_contains($message, 'connection') || str_contains($message, 'network')) {
            return 'network';
        }

        if (str_contains($message, 'authentication') || str_contains($message, 'unauthorized')) {
            return 'authentication';
        }

        if (str_contains($message, 'not found') || str_contains($message, 'invalid')) {
            return 'invalid_request';
        }

        return 'unknown';
    }

    /**
     * Determine if circuit breaker should be opened based on error category
     */
    protected function shouldOpenCircuitBreaker(string $errorCategory): bool
    {
        // Open circuit breaker for persistent network/rate limit errors
        $criticalErrors = ['rate_limit', 'network', 'timeout'];

        if (in_array($errorCategory, $criticalErrors)) {
            // Check failure count for this channel
            $failureKey = "notification_failures:{$this->channel}";
            $failures = Cache::increment($failureKey);
            Cache::put($failureKey, $failures, 300); // 5 minutes

            $threshold = config("notification.circuit_breaker_threshold.{$this->channel}")
                ?? config("notification.config.circuit_breaker_threshold.{$this->channel}")
                ?? 10;

            return $failures >= $threshold;
        }

        return false;
    }

    /**
     * Track metrics for monitoring
     */
    protected function trackMetrics(string $event, array $data): void
    {
        $trackMetrics = config('notification.track_metrics')
            ?? config('notification.config.track_metrics')
            ?? true;

        if (! $trackMetrics) {
            return;
        }

        try {
            $metricsKey = "notification_metrics:{$event}:".date('Y-m-d-H');
            $metrics = Cache::get($metricsKey, []);

            $metrics[] = array_merge($data, [
                'timestamp' => now()->toIso8601String(),
            ]);

            // Keep only last 1000 metrics per hour
            if (count($metrics) > 1000) {
                $metrics = array_slice($metrics, -1000);
            }

            Cache::put($metricsKey, $metrics, 3600);
        } catch (\Exception $e) {
            // Don't fail the job if metrics tracking fails
            Log::debug("Failed to track metrics: {$e->getMessage()}");
        }
    }

    /**
     * Mark notification as failed
     */
    protected function markNotificationAsFailed(): void
    {
        if ($this->notificationId) {
            if (isset($this->data['is_broadcast']) && $this->data['is_broadcast']) {
                // Update pivot table entry
                $notificationUser = NotificationUser::where('system_notification_id', $this->notificationId)
                    ->where('user_id', $this->data['user_id'] ?? null)
                    ->where('user_type', $this->data['user_type'] ?? null)
                    ->where('channel', $this->channel)
                    ->first();

                if ($notificationUser) {
                    $notificationUser->update(['status' => 'failed']);
                }

                $this->updateBroadcastStatus($this->notificationId);
            } else {
                $notification = Notification::find($this->notificationId);
                if ($notification) {
                    $notification->update(['status' => 'failed']);
                }
            }
        }
    }

    /**
     * Log retry attempt
     */
    protected function logRetryAttempt(): void
    {
        Log::info('Notification retry attempt', [
            'notification_id' => $this->notificationId,
            'channel' => $this->channel,
            'attempt' => $this->attempts(),
            'max_attempts' => $this->tries,
            'next_retry_in' => $this->calculateBackoff(),
        ]);
    }

    /**
     * Update overall broadcast notification status based on all recipients
     */
    protected function updateBroadcastStatus(int $notificationId): void
    {
        $notification = Notification::find($notificationId);
        if (! $notification || ! $notification->is_broadcast) {
            return;
        }

        $recipients = NotificationUser::where('system_notification_id', $notificationId)->get();

        $allSent = $recipients->every(fn ($r) => $r->status === 'sent');
        $allFailed = $recipients->every(fn ($r) => $r->status === 'failed');
        $hasPending = $recipients->contains(fn ($r) => $r->status === 'pending');

        $status = 'pending';
        if ($allSent) {
            $status = 'sent';
        } elseif ($allFailed && ! $hasPending) {
            $status = 'failed';
        }

        $notification->update([
            'status' => $status,
            'sent_at' => $status === 'sent' ? now() : $notification->sent_at,
        ]);
    }

    /**
     * Resolve title and message from translations based on user's language
     */
    protected function resolveTranslations(): void
    {
        $translations = $this->data['translations'] ?? [];

        // If translations not in data, try to get from notification record
        if (empty($translations) && $this->notificationId) {
            $notification = Notification::find($this->notificationId);
            if ($notification && isset($notification->data['translations'])) {
                $translations = $notification->data['translations'];
            }
        }

        // If no translations provided, use existing title and message
        if (empty($translations)) {
            return;
        }

        // Get user's preferred language
        $userLocale = $this->getUserLocale();
        $fallbackLocale = config('app.fallback_locale', 'en');

        // Try to get translation for user's locale
        $translation = $translations[$userLocale] ?? null;

        // Fallback to fallback locale if user's locale not available
        if (! $translation && isset($translations[$fallbackLocale])) {
            $translation = $translations[$fallbackLocale];
        }

        // Fallback to first available translation
        if (! $translation && ! empty($translations)) {
            $translation = reset($translations);
        }

        // Update title and message if translation found
        if ($translation) {
            $this->title = $translation['title'] ?? $this->title;
            $this->message = $translation['message'] ?? $this->message;
        }
    }

    /**
     * Get user's preferred locale
     */
    protected function getUserLocale(): string
    {
        // Try to get user model from data
        $userId = $this->data['user_id'] ?? null;
        $userType = $this->data['user_type'] ?? null;

        if ($userId && $userType && class_exists($userType)) {
            try {
                $user = $userType::find($userId);
                if ($user && isset($user->preferable_language)) {
                    return $user->preferable_language;
                }
            } catch (\Exception $e) {
                Log::debug("Could not fetch user for locale: {$e->getMessage()}");
            }
        }

        // Fallback to current app locale
        return app()->getLocale() ?? config('app.locale', 'en');
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Notification job failed permanently: {$exception->getMessage()}", [
            'channel' => $this->channel,
            'to' => is_array($this->to) ? $this->to : [$this->to],
            'exception' => $exception,
        ]);

        // Update notification status to failed
        if ($this->notificationId) {
            $notification = Notification::find($this->notificationId);
            if ($notification) {
                $notification->update(['status' => 'failed']);
            }
        }

        // Cleanup successful tokens cache on final failure
        if ($this->channel === 'fcm') {
            $this->cleanupSuccessfulTokens();
        }
    }

    /**
     * Store successful FCM tokens in cache for this notification attempt
     */
    protected function storeSuccessfulTokens(array $tokens): void
    {
        if (empty($tokens) || $this->channel !== 'fcm') {
            return;
        }

        $cacheKey = $this->getSuccessfulTokensCacheKey();
        $existing = Cache::get($cacheKey, []);
        $merged = array_unique(array_merge($existing, $tokens));

        // Cache for 1 hour (should be enough for all retries)
        Cache::put($cacheKey, $merged, 3600);
    }

    /**
     * Get successful FCM tokens from cache
     */
    protected function getSuccessfulTokens(): array
    {
        if ($this->channel !== 'fcm') {
            return [];
        }

        $cacheKey = $this->getSuccessfulTokensCacheKey();

        return Cache::get($cacheKey, []);
    }

    /**
     * Get cache key for successful tokens
     * Uses notification ID + hash of original tokens for stability across retries
     */
    protected function getSuccessfulTokensCacheKey(): string
    {
        // Use original tokens if available, otherwise current tokens
        $originalTokens = $this->data['_original_fcm_tokens'] ?? $this->to;

        // Create stable hash from original tokens
        $tokensHash = md5(implode('|', is_array($originalTokens) ? $originalTokens : [$originalTokens]));

        return "notification:successful_tokens:{$this->channel}:{$this->notificationId}:{$tokensHash}";
    }

    /**
     * Clean up successful tokens cache
     */
    protected function cleanupSuccessfulTokens(): void
    {
        if ($this->channel !== 'fcm') {
            return;
        }

        $cacheKey = $this->getSuccessfulTokensCacheKey();
        Cache::forget($cacheKey);
    }
}
