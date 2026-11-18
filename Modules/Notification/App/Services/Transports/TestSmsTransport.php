<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Transports;

use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Modules\Notification\App\Contracts\SmsTransportInterface;

final class TestSmsTransport implements SmsTransportInterface
{
    public function isTest(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('notification.test_sms_enabled');
    }

    private function key(string $recipient): string
    {
        return 'cartjoin:test-sms:'.hash('sha256', PhoneNormalizer::normalizePhone($recipient) ?? $recipient);
    }

    public function send(string $recipient, string $title, string $message): bool
    {
        if (! $this->isTest() || PhoneNormalizer::normalizePhone($recipient) === null || $message === '' || mb_strlen($message) > 10000) {
            return false;
        }
        Cache::put($this->key($recipient), Crypt::encryptString(json_encode(['title' => $title, 'message' => $message, 'is_test' => true, 'sent_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR)), now()->addMinutes(10));

        return true;
    }

    public function readTestMessage(string $recipient): ?array
    {
        if (! $this->isTest()) {
            throw new \RuntimeException('Test SMS access is unavailable in this environment.');
        }
        $encrypted = Cache::get($this->key($recipient));

        return is_string($encrypted) ? json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR) : null;
    }
}
