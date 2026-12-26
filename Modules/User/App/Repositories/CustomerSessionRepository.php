<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Repositories\NotificationPushEndpointRepository;
use Modules\User\App\Contracts\CustomerSessionRepositoryInterface;
use Modules\User\App\Enums\CustomerSessionSurface;
use Modules\User\App\Models\CustomerSession;
use Modules\User\App\Models\User;

final class CustomerSessionRepository extends CustomBaseRepository implements CustomerSessionRepositoryInterface
{
    public function model(): string
    {
        return CustomerSession::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function start(User $user, CustomerSessionSurface $surface, int $expiryMinutes): string
    {
        $identifier = bin2hex(random_bytes(32));
        CustomerSession::query()->create([
            'user_id' => $user->id,
            'session_hash' => hash('sha256', $identifier),
            'surface' => $surface,
            'token_version' => $user->token_version,
            'expires_at' => now()->addMinutes($expiryMinutes),
        ]);

        return $identifier;
    }

    public function active(User $user, string $identifier): bool
    {
        return $this->currentForUser($user)->where('session_hash', hash('sha256', $identifier))->exists();
    }

    public function listForUser(User $user, ?string $identifier, int $page = 1): LengthAwarePaginator
    {
        $currentHash = $identifier === null ? null : hash('sha256', $identifier);

        return $this->currentForUser($user)->latest('id')->paginate(20, ['*'], 'page', $page)->through(fn (CustomerSession $session): array => [
            'id' => $session->id,
            'surface' => $session->surface->label(),
            'current' => $session->session_hash === $currentHash,
            'created_at' => $session->created_at?->toIso8601String(),
            'expires_at' => $session->expires_at->toIso8601String(),
        ]);
    }

    public function findOwnedForUpdate(User $user, int $id): CustomerSession
    {
        return CustomerSession::query()->where('user_id', $user->id)->where('token_version', $user->token_version)
            ->lockForUpdate()->findOrFail($id);
    }

    public function revokeByIdentifier(User $user, string $identifier): void
    {
        if ($session = $this->lockByIdentifier($user, $identifier)) {
            $this->revoke($user, $session);
        }
    }

    public function lockByIdentifier(User $user, string $identifier): ?CustomerSession
    {
        return $this->currentForUser($user)->where('session_hash', hash('sha256', $identifier))->lockForUpdate()->first();
    }

    public function revoke(User $user, CustomerSession $session): void
    {
        $session->update(['revoked_at' => now()]);
        $user->fcmTokens()->where('customer_session_id', $session->id)->delete();
        app(NotificationPushEndpointRepository::class)->revoke($user, sessionId: (int) $session->id);
    }

    private function currentForUser(User $user): Builder
    {
        return CustomerSession::query()->where('user_id', $user->id)->where('token_version', $user->token_version)
            ->whereNull('revoked_at')->where('expires_at', '>', now());
    }
}
