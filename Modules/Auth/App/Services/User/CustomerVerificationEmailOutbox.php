<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Explicit local simulation only. No SMTP, public HTTP reader, or plaintext cache fallback. */
final class CustomerVerificationEmailOutbox
{
    public function enabled(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('auth.test_customer_email_enabled', false);
    }

    public function send(string $email, #[\SensitiveParameter] string $code): bool
    {
        if (! $this->enabled() || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        Cache::put($this->key($email), Crypt::encryptString(json_encode([
            'is_test' => true, 'message' => __('auth::customer.test_only').' — '.__('auth::customer.verification_message', ['code' => $code]),
            'sent_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR)), now()->addMinutes(5));

        return true;
    }

    public function read(string $email): ?array
    {
        if (! $this->enabled()) {
            throw new \RuntimeException('The local verification email outbox is disabled.');
        }
        $payload = Cache::get($this->key($email));

        return is_string($payload) ? json_decode(Crypt::decryptString($payload), true, flags: JSON_THROW_ON_ERROR) : null;
    }

    private function key(string $email): string
    {
        return 'customer-verification:test-email:'.hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
    }
}
