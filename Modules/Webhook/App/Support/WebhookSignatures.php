<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Support;

use DateTimeInterface;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;

final class WebhookSignatures
{
    public const MAX_OVERLAP_HOURS = 168;

    public static function headers(TenantWebhook $webhook, TenantWebhookDelivery $delivery, DateTimeInterface $signedAt): array
    {
        $body = (string) $delivery->payload_body;
        $timestamp = (string) $signedAt->getTimestamp();
        $version = (int) $webhook->secret_version;
        $previous = $webhook->hasSecretOverlap($signedAt) ? $webhook->previous_secret : null;
        $signatures = [self::versionedSignature($version, $timestamp, $body, $webhook->secret)];
        if ($previous !== null) {
            $signatures[] = self::versionedSignature($version - 1, $timestamp, $body, $previous);
        }

        return [
            'X-Webhook-Timestamp' => (string) $delivery->signature_timestamp,
            'X-Webhook-Signature' => hash_hmac('sha256', $delivery->signature_timestamp.'.'.$body, $previous ?? $webhook->secret),
            'X-Webhook-Signed-At' => $timestamp,
            'X-Webhook-Signature-V2' => implode(',', $signatures),
        ];
    }

    private static function versionedSignature(int $version, string $timestamp, string $body, #[\SensitiveParameter] string $secret): string
    {
        return $version.'='.hash_hmac('sha256', "v2.{$version}.{$timestamp}.{$body}", $secret);
    }
}
