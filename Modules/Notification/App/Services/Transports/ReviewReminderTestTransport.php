<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Transports;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\NotificationRepositoryInterface;
use Modules\Notification\App\Contracts\ReviewReminderTransportInterface;
use Modules\Notification\App\Enums\MarketingTestAcceptanceKind;
use Modules\User\App\Models\User;

final class ReviewReminderTestTransport implements ReviewReminderTransportInterface
{
    public function __construct(private readonly NotificationRepositoryInterface $notifications) {}

    public function available(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('notification.review_reminder_test_enabled', false);
    }

    private function guard(int $tenantId): void
    {
        if (! $this->available() || app(TenantContextInterface::class)->id() !== $tenantId || DB::transactionLevel() < 1) {
            throw new \DomainException('Guarded reminder acceptance is unavailable.');
        }
    }

    private function reserve(int $tenantId, string $key, int $channel, array $payload): bool
    {
        if (! preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw new \DomainException('Invalid reminder dedup key.');
        }
        $inserted = DB::table('marketing_test_acceptances')->insertOrIgnore(['tenant_id' => $tenantId, 'delivery_key' => $key,
            'channel' => $channel, 'encrypted_payload' => Crypt::encryptString(json_encode($payload + ['is_test' => true], JSON_THROW_ON_ERROR)),
            'accepted_at' => now(), 'expires_at' => now()->addDay()]) === 1;
        if (! $inserted) {
            $receipt = DB::table('marketing_test_acceptances')->where('tenant_id', $tenantId)->where('delivery_key', $key)->lockForUpdate()->first();
            if (! $receipt || (int) $receipt->channel !== $channel) {
                throw new \DomainException('Acceptance identity collision.');
            }
            if ($receipt->encrypted_payload !== null) {
                $retained = json_decode(Crypt::decryptString($receipt->encrypted_payload), true, flags: JSON_THROW_ON_ERROR);
                if (($retained['purpose'] ?? null) !== $payload['purpose']) {
                    throw new \DomainException('Acceptance purpose collision.');
                }
            }
        }

        return $inserted;
    }

    public function acceptInbox(int $tenantId, int $userId, string $key, string $title, string $message, array $metadata): bool
    {
        $this->guard($tenantId);
        // Permanent kind3/4 distinguish Review purpose even after payload expiry.
        // Dedup tombstones survive central encrypted-payload expiry.
        if (! $this->reserve($tenantId, $key, MarketingTestAcceptanceKind::REVIEW_INBOX->value, ['purpose' => 'purchase_feedback_inbox'])) {
            return true;
        }
        $this->notifications->create(['tenant_id' => $tenantId, 'user_id' => $userId, 'user_type' => User::class,
            'channel' => 'database', 'type' => 'custom', 'status' => 'sent', 'sent_at' => now(),
            'title' => $title, 'message' => $message, 'translations' => [in_array($metadata['language'] ?? 'en', ['en', 'ar'], true) ? ($metadata['language'] ?? 'en') : 'en' => ['title' => $title, 'message' => $message]],
            'data' => $metadata + ['purpose' => 'purchase_feedback', 'dedup_key' => $key,
                'acceptance_mode' => 'transactional_inbox', 'is_test' => true]]);

        return true;
    }

    public function acceptSmsTest(int $tenantId, string $key, string $phone, string $language, int $products): bool
    {
        $this->guard($tenantId);
        if (PhoneNormalizer::normalizePhone($phone) === null || $products < 1) {
            return false;
        }
        $message = $language === 'ar' ? 'يمكنك مشاركة تقييمك للمنتجات التي استلمتها من هذا المتجر. لا تحتاج إلى تقييم منتج سبق أن قيّمته.'
            : 'You can review products received from this store. You do not need to review a product you already reviewed.';
        $this->reserve($tenantId, $key, MarketingTestAcceptanceKind::REVIEW_SMS_TEST->value, ['purpose' => 'purchase_feedback', 'phone' => $phone, 'language' => $language, 'message' => $message, 'products' => $products]);

        return true;
    }
}
