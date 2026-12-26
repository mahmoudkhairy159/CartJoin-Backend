<?php

declare(strict_types=1);

namespace Modules\Auth\App\Repositories;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Modules\Auth\App\Contracts\User\CustomerVerificationChallengeRepositoryInterface;
use Modules\Auth\App\Models\CustomerVerificationChallenge;
use Prettus\Repository\Eloquent\BaseRepository;

final class CustomerVerificationChallengeRepository extends BaseRepository implements CustomerVerificationChallengeRepositoryInterface
{
    public function model(): string
    {
        return CustomerVerificationChallenge::class;
    }

    public function lockDestination(string $destination, string $hash, int $purpose): CustomerVerificationChallenge
    {
        $this->model->newQuery()->insertOrIgnore([
            'public_id' => (string) Str::uuid(), 'destination_hash' => $hash,
            'destination' => Crypt::encryptString($destination), 'purpose' => $purpose,
            'expires_at' => now()->subSecond(), 'issued_at' => now()->subDay(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->model->newQuery()->where('destination_hash', $hash)->where('purpose', $purpose)->lockForUpdate()->firstOrFail();
    }

    public function lockPublic(string $id, int $purpose): ?CustomerVerificationChallenge
    {
        return $this->model->newQuery()->where('public_id', $id)->where('purpose', $purpose)->lockForUpdate()->first();
    }

    public function lockRecovery(string $hash, int $purpose): ?CustomerVerificationChallenge
    {
        return $this->model->newQuery()->where('destination_hash', $hash)->where('purpose', $purpose)->lockForUpdate()->first();
    }

    public function lockId(int $id): ?CustomerVerificationChallenge
    {
        return $this->model->newQuery()->whereKey($id)->lockForUpdate()->first();
    }

    public function pruneExpired(): int
    {
        return $this->model->newQuery()->where('expires_at', '<', now()->subDay())->delete();
    }

    public function persist(CustomerVerificationChallenge $challenge, array $changes = []): void
    {
        if (! $challenge->forceFill($changes)->save()) {
            throw new \RuntimeException('Customer verification state was not saved.');
        }
    }
}
