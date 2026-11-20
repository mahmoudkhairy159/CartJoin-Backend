<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Drivers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FcmNotification;
use Kreait\Laravel\Firebase\Facades\Firebase;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationDriverInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

class FcmDriver implements NotificationDriverInterface
{
    /**
     * Send notification via Firebase Cloud Messaging (FCM)
     *
     * @param  string|array  $to  FCM token(s) - can be a single token string or array of tokens
     * @param  string  $title  Notification title
     * @param  string  $message  Notification message/body
     * @param  array  $data  Additional data including notification_id, user_id, custom data, etc.
     * @return bool|array Boolean for single token, array with results for multiple tokens
     */
    public function send(string|array $to, string $title, string $message, array $data = []): bool|array
    {
        try {
            // Normalize to array
            $tokens = is_array($to) ? $to : [$to];

            // Filter out empty tokens
            $tokens = array_filter($tokens, fn ($token) => ! empty($token));

            // Validate FCM tokens
            if (empty($tokens)) {
                Log::warning('Empty FCM tokens for notification', [
                    'notification_id' => $data['notification_id'] ?? null,
                ]);

                return [
                    'successful' => [],
                    'failed' => [],
                    'invalid' => [],
                ];
            }

            // Get Firebase messaging instance
            $messaging = Firebase::messaging();

            // Prepare notification payload
            $fcmNotification = FcmNotification::create($title, $message);

            // Prepare data payload (remove notification_id from data as it's internal)
            $payloadData = $data;
            unset($payloadData['notification_id'], $payloadData['user_id'], $payloadData['user_type'], $payloadData['attempt'], $payloadData['job_id']);

            // Convert all data values to strings (FCM requirement)
            $payloadData = array_map(fn ($value) => is_array($value) || $value instanceof \stdClass ? json_encode($value) : (string) $value, $payloadData);

            // Track results per token
            $results = [
                'successful' => [],
                'failed' => [],
                'invalid' => [], // Tokens that should be deactivated
            ];

            if (count($tokens) === 1) {
                // Single token - use CloudMessage
                $token = $tokens[0];
                try {
                    $cloudMessage = CloudMessage::withTarget('token', $token)
                        ->withNotification($fcmNotification)
                        ->withData($payloadData);

                    $result = $messaging->send($cloudMessage);

                    Log::info('FCM notification sent (single)', [
                        'token' => substr($token, 0, 20).'...',
                        'title' => $title,
                        'message' => $message,
                        'notification_id' => $data['notification_id'] ?? null,
                        'message_id' => $result,
                    ]);

                    if ($result !== null) {
                        $results['successful'][] = $token;
                    } else {
                        $results['failed'][] = $token;
                    }

                    return $results;
                } catch (NotFound $e) {
                    // Token is invalid - should be deactivated
                    $this->deactivateInvalidTokens([$token], $data['user_id'] ?? null, $data['user_type'] ?? null);
                    Log::warning("FCM token not found (invalid): {$e->getMessage()}", [
                        'token' => substr($token, 0, 20).'...',
                        'notification_id' => $data['notification_id'] ?? null,
                    ]);

                    $results['invalid'][] = $token;

                    return $results;
                } catch (InvalidArgument $e) {
                    // Invalid token format
                    $this->deactivateInvalidTokens([$token], $data['user_id'] ?? null, $data['user_type'] ?? null);
                    Log::warning("FCM token invalid format: {$e->getMessage()}", [
                        'token' => substr($token, 0, 20).'...',
                        'notification_id' => $data['notification_id'] ?? null,
                    ]);

                    $results['invalid'][] = $token;

                    return $results;
                }
            } else {
                // Multiple tokens - send to each token individually
                Log::info('FCM driver: Processing multiple tokens', [
                    'tokens_count' => count($tokens),
                    'notification_id' => $data['notification_id'] ?? null,
                    'all_tokens' => $tokens, // Log all tokens for debugging
                ]);

                foreach ($tokens as $index => $token) {
                    try {
                        Log::debug("FCM driver: Attempting to send to token #{$index}", [
                            'token' => $token, // Full token for debugging
                            'token_preview' => substr($token, 0, 20).'...',
                            'notification_id' => $data['notification_id'] ?? null,
                        ]);

                        $cloudMessage = CloudMessage::withTarget('token', $token)
                            ->withNotification($fcmNotification)
                            ->withData($payloadData);

                        $result = $messaging->send($cloudMessage);
                        if ($result !== null) {
                            $results['successful'][] = $token;
                            Log::info("FCM driver: Token #{$index} sent successfully", [
                                'token' => $token,
                                'token_preview' => substr($token, 0, 20).'...',
                                'message_id' => $result,
                                'notification_id' => $data['notification_id'] ?? null,
                            ]);
                        } else {
                            $results['failed'][] = $token;
                            Log::warning("FCM driver: Token #{$index} failed (null result)", [
                                'token' => $token,
                                'token_preview' => substr($token, 0, 20).'...',
                                'notification_id' => $data['notification_id'] ?? null,
                            ]);
                        }
                    } catch (NotFound $e) {
                        // Token is invalid/expired - should be deactivated
                        $results['invalid'][] = $token;
                        Log::warning("FCM driver: Token #{$index} not found (invalid/expired)", [
                            'token' => $token, // Full token for debugging invalid tokens
                            'token_preview' => substr($token, 0, 20).'...',
                            'error' => $e->getMessage(),
                            'notification_id' => $data['notification_id'] ?? null,
                        ]);
                    } catch (InvalidArgument $e) {
                        // Invalid token format
                        $results['invalid'][] = $token;
                        Log::warning("FCM driver: Token #{$index} has invalid format", [
                            'token' => $token, // Full token for debugging
                            'token_preview' => substr($token, 0, 20).'...',
                            'error' => $e->getMessage(),
                            'notification_id' => $data['notification_id'] ?? null,
                        ]);
                    } catch (\Exception $e) {
                        // Temporary failure - can retry
                        $results['failed'][] = $token;
                        Log::warning("FCM driver: Token #{$index} temporary failure (will retry)", [
                            'token' => $token,
                            'token_preview' => substr($token, 0, 20).'...',
                            'error' => $e->getMessage(),
                            'notification_id' => $data['notification_id'] ?? null,
                        ]);
                    }
                }

                // Deactivate invalid tokens
                if (! empty($results['invalid']) && ! empty($data['user_id']) && ! empty($data['user_type'])) {
                    $this->deactivateInvalidTokens($results['invalid'], $data['user_id'], $data['user_type']);
                }

                $totalSuccessful = count($results['successful']);
                $totalFailed = count($results['failed']);
                $totalInvalid = count($results['invalid']);

                Log::info('FCM notification batch completed', [
                    'tokens_count' => count($tokens),
                    'successful' => $totalSuccessful,
                    'failed' => $totalFailed,
                    'invalid' => $totalInvalid,
                    'successful_tokens' => $results['successful'], // Full tokens for debugging
                    'failed_tokens' => $results['failed'], // Full tokens for debugging
                    'invalid_tokens' => $results['invalid'], // Full tokens for debugging
                    'title' => $title,
                    'message' => $message,
                    'notification_id' => $data['notification_id'] ?? null,
                ]);

                // Return detailed results for multiple tokens
                return $results;
            }
        } catch (InvalidArgument $e) {
            Log::error("FCM notification failed: Invalid argument - {$e->getMessage()}", [
                'tokens' => $tokens ?? (is_array($to) ? $to : [$to]),
                'notification_id' => $data['notification_id'] ?? null,
                'error' => $e->getMessage(),
            ]);

            return [
                'successful' => [],
                'failed' => [],
                'invalid' => $tokens ?? (is_array($to) ? $to : [$to]),
            ];
        } catch (NotFound $e) {
            Log::warning("FCM notification failed: Token not found - {$e->getMessage()}", [
                'tokens' => $tokens ?? (is_array($to) ? $to : [$to]),
                'notification_id' => $data['notification_id'] ?? null,
                'error' => $e->getMessage(),
            ]);

            return [
                'successful' => [],
                'failed' => [],
                'invalid' => $tokens ?? (is_array($to) ? $to : [$to]),
            ];
        } catch (\Exception $e) {
            Log::error("FCM notification failed: {$e->getMessage()}", [
                'tokens' => $tokens ?? (is_array($to) ? $to : [$to]),
                'notification_id' => $data['notification_id'] ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'successful' => [],
                'failed' => $tokens ?? (is_array($to) ? $to : [$to]),
                'invalid' => [],
            ];
        }
    }

    /**
     * Deactivate invalid FCM tokens in database
     */
    protected function deactivateInvalidTokens(array $invalidTokens, ?int $userId, ?string $userType): void
    {
        if (empty($invalidTokens) || ! $userId || ! $userType) {
            return;
        }

        try {
            // Map user types to their FCM token tables/models
            $tokenTableMap = [
                User::class => 'fcm_tokens',
                Admin::class => 'admin_fcm_tokens',
                TenantAdmin::class => 'tenant_admin_fcm_tokens',
            ];

            $foreignKeyMap = [
                'fcm_tokens' => 'user_id',
                'admin_fcm_tokens' => 'admin_id',
                'tenant_admin_fcm_tokens' => 'tenant_admin_id',
            ];

            $table = $tokenTableMap[$userType] ?? null;
            $foreignKey = $table ? ($foreignKeyMap[$table] ?? null) : null;

            if ($table && $foreignKey) {
                // Actor-token tables are identity-owned rather than tenant-owned;
                // invalidation is constrained to the explicit global actor id.
                $updated = DB::table($table)
                    ->where($foreignKey, $userId)
                    ->whereIn('token', $invalidTokens)
                    ->update([
                        'is_active' => false,
                        'updated_at' => now(),
                    ]);

                if ($updated > 0) {
                    Log::info('Deactivated invalid FCM tokens', [
                        'user_id' => $userId,
                        'user_type' => $userType,
                        'invalid_count' => count($invalidTokens),
                        'deactivated_count' => $updated,
                    ]);
                }
            }
        } catch (\Exception $e) {
            Log::error("Failed to deactivate invalid tokens: {$e->getMessage()}", [
                'user_id' => $userId,
                'user_type' => $userType,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
