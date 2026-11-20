<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCard;
use RuntimeException;

final class GiftCardCodeService
{
    public function generate(): string
    {
        return 'GC-'.implode('-', str_split(strtoupper(bin2hex(random_bytes(12))), 6));
    }

    public function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', trim($code)));
    }

    public function digest(int $tenantId, string $rawCode, ?int $version = null): string
    {
        $version ??= $this->currentVersion();
        $key = $this->digestKeys()[$version] ?? '';
        if ($key === '') {
            throw new RuntimeException('Gift-card digest key version is not configured.');
        }

        return hash_hmac('sha256', $tenantId.'|'.$this->normalize($rawCode), $key);
    }

    public function identity(int $tenantId, string $rawCode): array
    {
        return [
            'code_digest' => $this->digest($tenantId, $rawCode),
            'code_digest_version' => $this->currentVersion(),
            'code_prefix' => $this->prefix($rawCode), 'code_last_four' => $this->lastFour($rawCode),
        ];
    }

    public function findProof(int $tenantId, string $rawCode, bool $lock = false): ?GiftCard
    {
        $digests = [];
        foreach ($this->digestKeys() as $version => $key) {
            if ($key !== '') {
                $digests[$version] = $this->digest($tenantId, $rawCode, $version);
            }
        }
        if ($digests === []) {
            throw new RuntimeException('Gift-card digest keys are not configured.');
        }

        $query = app(GiftCardRepositoryInterface::class)->queryForTenant($tenantId)->whereNull('legacy_quarantined_at')
            ->where(function ($query) use ($digests): void {
                foreach ($digests as $version => $digest) {
                    $query->orWhere(fn ($versioned) => $versioned->where('code_digest_version', $version)->where('code_digest', $digest));
                }
            });

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function currentVersion(): int
    {
        return (int) config('giftcard.code_digest_version', 1);
    }

    private function digestKeys(): array
    {
        return [
            1 => (string) config('giftcard.code_digest_key'),
            2 => (string) config('giftcard.code_digest_key_v2'),
        ];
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
        }
        RateLimiter::hit($key, 60);
    }
}
