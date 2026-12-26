<?php

declare(strict_types=1);

namespace Modules\Notification\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Models\NotificationPushEndpoint;
use Modules\User\App\Models\User;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use Prettus\Repository\Eloquent\BaseRepository;

final class NotificationPushEndpointRepository extends BaseRepository implements NotificationPushEndpointRepositoryInterface
{
    public function model(): string
    {
        return NotificationPushEndpoint::class;
    }

    public function register(Model $actor, #[\SensitiveParameter] array $data, ?int $sessionId = null, ?string $staffSession = null): bool
    {
        $type = NotificationUserType::fromClass($actor::class);
        $token = trim($data['token']);
        if ($type === null || $token === '' || ! $actor->is_active || $actor->blocked || $actor->deleted_by_user_at !== null
            || ($actor instanceof User && $actor->is_guest)) {
            return false;
        }

        return DB::transaction(function () use ($actor, $type, $data, $token, $sessionId, $staffSession): bool {
            $current = $actor::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            if (! $current->is_active || $current->blocked || $current->deleted_by_user_at !== null
                || (int) ($current->token_version ?? 1) !== (int) ($actor->token_version ?? 1)
                || ($current instanceof User && $current->is_guest)) {
                return false;
            }
            $hash = hash('sha256', $token);
            $device = $data['device_id'] ?? null;
            NotificationPushEndpoint::upsert([[
                'provider_project' => $this->project(),
                'token_hash' => $hash,
                'token' => Crypt::encryptString($token),
                'recipient_type' => $type->value,
                'recipient_id' => $actor->getKey(),
                'token_version' => $actor->token_version ?? 1,
                'customer_session_id' => $sessionId,
                'staff_session_hash' => $staffSession !== null ? hash('sha256', $staffSession) : null,
                'device_id' => $device,
                'expires_at' => now()->addDays(max(1, (int) config('notification.push_endpoint_ttl_days', 60))),
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['provider_project', 'token_hash'], [
                'token', 'recipient_id', 'recipient_type', 'token_version', 'customer_session_id', 'staff_session_hash', 'device_id',
                'expires_at', 'updated_at',
            ]);

            if ($device !== null && $device !== '') {
                $this->ownedBy($actor)->where('device_id', $device)->where('token_hash', '!=', $hash)->delete();
            }

            return true;
        }, 3);
    }

    public function revoke(Model $actor, #[\SensitiveParameter] ?string $token = null, ?int $sessionId = null, ?string $staffSession = null): void
    {
        $query = $this->ownedBy($actor);
        if ($token !== null) {
            $query->where('token_hash', hash('sha256', trim($token)));
        }
        if ($sessionId !== null) {
            $query->where('customer_session_id', $sessionId);
        }
        if ($staffSession !== null) {
            $query->where('staff_session_hash', hash('sha256', $staffSession));
        }
        $query->delete();
    }

    public function staffSession(string $guard): ?string
    {
        try {
            $id = auth()->guard($guard)->getPayload()->get('notification_session');
        } catch (JWTException) {
            return null;
        }

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function active(Model $actor, ?int $endpointId = null): Collection
    {
        return $this->activeQuery($actor, $endpointId)->orderBy('id')->get();
    }

    public function withLockedEndpoint(Model $actor, NotificationPushEndpoint $endpoint, callable $send): mixed
    {
        return DB::transaction(function () use ($actor, $endpoint, $send): mixed {
            $current = $this->activeQuery($actor, $endpoint->id)
                ->where('token_hash', $endpoint->token_hash)->lockForUpdate()->first();

            return $current ? $send($current) : null;
        });
    }

    private function activeQuery(Model $actor, ?int $endpointId): Builder
    {
        $query = $this->ownedBy($actor)
            ->where('expires_at', '>', now())
            ->where('token_version', $actor->token_version ?? 1);
        if ($endpointId !== null) {
            $query->whereKey($endpointId);
        }
        if ($actor instanceof User) {
            $query->where(function (Builder $endpoints) use ($actor): void {
                $endpoints->whereNull('customer_session_id')
                    ->orWhereExists(fn ($session) => $session->selectRaw('1')->from('customer_sessions')
                        ->whereColumn('customer_sessions.id', 'notification_push_endpoints.customer_session_id')
                        ->where('customer_sessions.user_id', $actor->getKey())
                        ->where('customer_sessions.token_version', $actor->token_version ?? 1)
                        ->whereNull('customer_sessions.revoked_at')
                        ->where('customer_sessions.expires_at', '>', now()));
            });
        }

        return $query;
    }

    public function recordOutcome(Model $actor, NotificationPushEndpoint $endpoint, bool $accepted): void
    {
        $query = $this->ownedBy($actor)->whereKey($endpoint->id)
            ->where('token_hash', $endpoint->token_hash)->where('updated_at', $endpoint->updated_at);
        if ($accepted) {
            $query->toBase()->update(['last_used_at' => now()]);
        } else {
            $query->delete();
        }
    }

    public function pruneExpired(): void
    {
        NotificationPushEndpoint::query()->where('expires_at', '<=', now())->delete();
    }

    private function ownedBy(Model $actor): Builder
    {
        return NotificationPushEndpoint::query()->where('provider_project', $this->project())
            ->where('recipient_type', NotificationUserType::fromClass($actor::class)?->value)
            ->where('recipient_id', $actor->getKey());
    }

    private function project(): string
    {
        $project = config('firebase.default', 'app');

        return (string) (config("firebase.projects.{$project}.credentials.project_id") ?? $project);
    }
}
