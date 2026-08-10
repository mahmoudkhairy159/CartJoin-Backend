<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class GiftCardCodeService
{
    public function generate(): string
    {
        $raw = strtoupper(bin2hex(random_bytes(12)));

        return 'GC-'.implode('-', str_split($raw, 6));
    }

    public function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', trim($code)));
    }

    public function digest(int $tenantId, string $rawCode): string
    {
        $key = (string) config('giftcard.code_digest_key');
        if ($key === '') {
            throw new RuntimeException('GiftCard digest key is not configured.');
        }

        return hash_hmac('sha256', $tenantId.'|'.$this->normalize($rawCode), $key);
    }

    public function prefix(string $rawCode): string
    {
        return substr($this->normalize($rawCode), 0, 4);
    }

    public function lastFour(string $rawCode): string
    {
        return substr($this->normalize($rawCode), -4);
    }

    public function masked(string $rawCode): string
    {
        return $this->prefix($rawCode).'-••••-'.$this->lastFour($rawCode);
    }

    public function assertProofAllowed(int $tenantId, string $actorKey): void
    {
        $key = 'gift-card-proof:'.$tenantId.':'.hash('sha256', $actorKey);
        if (RateLimiter::tooManyAttempts($key, (int) config('giftcard.proof_attempts_per_minute', 10))) {
            throw ValidationException::withMessages(['code' => __('giftcard::app.proof_throttled')]);
        } RateLimiter::hit($key, 60);
    }
}
