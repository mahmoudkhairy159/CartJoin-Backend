<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Contracts\GuestShoppingIdentityReadInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRepositoryInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementServiceInterface;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;
use Modules\Storefront\App\DTOs\ShoppingMeasurementState;
use Modules\Storefront\App\Enums\ShoppingMeasurementActor;
use Modules\Storefront\App\Models\ShoppingJourney;
use Modules\Storefront\App\Support\ShoppingMeasurementTransaction;

final class ShoppingMeasurementService implements ShoppingMeasurementRequestContextInterface, ShoppingMeasurementServiceInterface
{
    public function __construct(private readonly ShoppingMeasurementRepositoryInterface $repo, private readonly TenantContextInterface $tenant, private readonly GuestShoppingIdentityReadInterface $guests) {}

    public function policy(int $tenantId): array
    {
        $this->scope($tenantId);
        try {
            $p = $this->repo->policy($tenantId);
        } catch (\Throwable $error) {
            ShoppingMeasurementTransaction::failed($error);
            $p = null;
        }

        return ['scope_key' => hash_hmac('sha256', 'shopping-scope:v1:'.$tenantId, (string) config('app.key')), 'enabled' => (bool) ($p?->enabled ?? false), 'notice_version' => (int) ($p?->notice_version ?? 1),
            'notice' => ['en' => 'Allow optional shopping measurement for this store? The store records product views, shopping steps, and visible banner impressions and clicks to understand how shoppers use the store. This is separate from marketing permission. You can turn it off at any time.',
                'ar' => 'هل تسمح بقياس اختياري للتسوق في هذا المتجر؟ يسجل المتجر مشاهدات المنتجات وخطوات التسوق ومرات ظهور اللافتات والنقر عليها لفهم كيفية استخدام المتسوقين للمتجر. هذا الإذن منفصل عن التسويق، ويمكنك إيقافه في أي وقت.'], 'journey_seconds' => 86400];
    }

    public function updatePolicy(int $tenantId, bool $enabled, int $expectedVersion): array
    {
        $this->scope($tenantId);
        DB::transaction(function () use ($tenantId, $enabled, $expectedVersion): void {
            $this->repo->lockTenant($tenantId);
            $p = $this->repo->policy($tenantId, true);
            $version = (int) ($p?->notice_version ?? 1);
            abort_if($expectedVersion !== $version, 409);
            if ((bool) ($p?->enabled ?? false) !== $enabled) {
                $this->repo->updatePolicy($tenantId, $enabled, $version + 1);
            }
        });

        return $this->policy($tenantId);
    }

    public function admit(int $tenantId, int $noticeVersion, Request $request): array
    {
        $this->scope($tenantId);

        return DB::transaction(function () use ($tenantId, $noticeVersion, $request): array {
            $this->repo->lockTenant($tenantId);
            $policy = $this->repo->policy($tenantId, true);
            $dto = $this->policy($tenantId);
            if (! $policy || ! $policy->enabled) {
                return ['error' => 'measurement_unavailable', 'policy' => $dto];
            }
            if ((int) $policy->notice_version !== $noticeVersion) {
                return ['error' => 'measurement_policy_changed', 'policy' => $dto];
            }
            $existing = $this->forRequest($request);
            $token = (string) $request->header('X-Shopping-Journey', '');
            if ($existing) {
                $j = $this->repo->journey($tenantId, $existing->journeyId);

                return ['token' => $token, 'admitted_at' => $j->admitted_at->toIso8601String(), 'expires_at' => $j->expires_at->toIso8601String(), 'policy' => $dto, 'choice' => 'allowed', 'reused' => true];
            }
            $principal = $this->principal($request, $tenantId);
            $token = bin2hex(random_bytes(32));
            $now = now()->utc();
            $test = (bool) config('storefront.measurement_source_is_test', false);
            $j = $this->repo->createJourney(['tenant_id' => $tenantId, 'token_hash' => hash('sha256', $token), 'policy_version' => $noticeVersion, 'banner_measurement_allowed' => 1, 'actor_kind' => $principal['kind']->value, 'actor_hash' => $principal['hash'] ?: null,
                'is_test' => (int) $test, 'test_marked_at' => $test ? $now : null, 'admitted_at' => $now, 'expires_at' => $now->copy()->addHours(24), 'observed_at' => $now]);

            return ['token' => $token, 'admitted_at' => $j->admitted_at->toIso8601String(), 'expires_at' => $j->expires_at->toIso8601String(), 'policy' => $dto, 'choice' => 'allowed', 'reused' => false];
        });
    }

    public function current(int $tenantId, Request $request): array
    {
        $this->scope($tenantId);
        $base = ['choice' => 'off', 'status' => 'missing', 'admitted_at' => null, 'expires_at' => null, 'policy' => $this->policy($tenantId)];
        try {
            $token = (string) $request->header('X-Shopping-Journey', '');
            if (! $this->validToken($token)) {
                return $base;
            }$j = $this->repo->byToken($tenantId, hash('sha256', $token));
            if (! $j) {
                return $base;
            }
            $status = $this->status($j, $this->repo->policy($tenantId));
            if ($status === 'active' && ! $this->compatible($j, $this->principal($request, $tenantId))) {
                $this->invalidate($j);
                $status = 'context_changed';
            }

            return ['choice' => $status === 'active' ? 'allowed' : 'off', 'status' => $status, 'admitted_at' => $j->admitted_at->toIso8601String(), 'expires_at' => $j->expires_at->toIso8601String(), 'policy' => $base['policy']];
        } catch (\Throwable $e) {
            ShoppingMeasurementTransaction::failed($e);

            return $base;
        }
    }

    public function withdraw(int $tenantId, Request $request): array
    {
        $this->scope($tenantId);
        $token = (string) $request->header('X-Shopping-Journey', '');
        if ($this->validToken($token)) {
            DB::transaction(function () use ($tenantId, $token): void {
                $this->repo->lockTenant($tenantId);
                $j = $this->repo->byToken($tenantId, hash('sha256', $token), true);
                if ($j && $j->revoked_at === null) {
                    $j->update(['revoked_at' => now()->utc()]);
                }
            });
        }

        return ['choice' => 'off', 'policy' => $this->policy($tenantId)];
    }

    public function forRequest(Request $request): ?ShoppingJourneyContext
    {
        if ($request->attributes->get('shopping_measurement.disabled', false)) {
            return null;
        }
        $state = $request->attributes->get('shopping.measurement.state');
        if (! $state instanceof ShoppingMeasurementState) {
            $state = new ShoppingMeasurementState;
            $request->attributes->set('shopping.measurement.state', $state);
        }
        if ($state->disabled) {
            return null;
        }
        try {
            $tenantId = $this->tenant->id();
            $token = (string) $request->header('X-Shopping-Journey', '');
            if (! $tenantId || ! $this->validToken($token)) {
                return null;
            }
            $j = $this->repo->byToken($tenantId, hash('sha256', $token));
            if (! $j || $this->status($j, $this->repo->policy($tenantId)) !== 'active') {
                return null;
            }
            $principal = $this->principal($request, $tenantId);
            if (! $this->compatible($j, $principal)) {
                $user = Auth::guard('user-api')->user();
                if ($j->actor_kind === ShoppingMeasurementActor::AUTHENTICATED->value && $user && ! $user->is_guest && hash_equals((string) $j->actor_hash, $this->actorHash($tenantId, ShoppingMeasurementActor::AUTHENTICATED, (int) $user->id))) {
                    $principal = ['kind' => ShoppingMeasurementActor::AUTHENTICATED, 'id' => (int) $user->id, 'user' => (int) $user->id, 'session' => null, 'hash' => $this->actorHash($tenantId, ShoppingMeasurementActor::AUTHENTICATED, (int) $user->id)];
                } else {
                    $this->invalidate($j);

                    return null;
                }
            }

            return new ShoppingJourneyContext($tenantId, (int) $j->id, $principal['kind'], $principal['id'], $principal['user'], $principal['session'], $principal['hash'], $state);
        } catch (\Throwable $e) {
            $state->disabled = true;
            ShoppingMeasurementTransaction::failed($e);

            return null;
        }
    }

    public function principal(Request $request, int $tenantId): array
    {
        $guest = $request->attributes->get('guest.shopping');
        $user = Auth::guard('user-api')->user();
        $transfer = in_array($request->route()?->getName(), ['user-api.cart.merge-guest', 'guest-api.claim'], true);
        if (! $guest && (! $user || $user->is_guest || $transfer) && $request->header('X-Guest-Token')) {
            $guest = $this->guests->resolve((string) $request->header('X-Guest-Token'), $tenantId);
        }
        if ($guest) {
            $id = is_array($guest) ? $guest['session_id'] : (int) $guest->id;
            $owner = is_array($guest) ? $guest['guest_user_id'] : (int) $guest->user_id;

            return ['kind' => ShoppingMeasurementActor::GUEST, 'id' => $id, 'user' => $owner, 'session' => $id, 'hash' => $this->actorHash($tenantId, ShoppingMeasurementActor::GUEST, $id)];
        }
        if ($user && ! $user->is_guest && $user->is_active && ! $user->blocked && $user->deleted_by_user_at === null) {
            return ['kind' => ShoppingMeasurementActor::AUTHENTICATED, 'id' => (int) $user->id, 'user' => (int) $user->id, 'session' => null, 'hash' => $this->actorHash($tenantId, ShoppingMeasurementActor::AUTHENTICATED, (int) $user->id)];
        }

        return ['kind' => ShoppingMeasurementActor::ANONYMOUS, 'id' => null, 'user' => null, 'session' => null, 'hash' => ''];
    }

    public function actorHash(int $tenantId, ShoppingMeasurementActor $kind, int $id): string
    {
        return hash_hmac('sha256', 'shopping-actor:v1:'.$tenantId.':'.$kind->value.':'.$id, (string) config('app.key'));
    }

    public function status(ShoppingJourney $journey, ?object $policy): string
    {
        if ($journey->revoked_at !== null) {
            return 'revoked';
        }
        if ($journey->context_invalidated_at !== null) {
            return 'context_changed';
        }
        if ($journey->expires_at->lessThanOrEqualTo(now()->utc())) {
            return 'expired';
        }
        if (! $policy || ! $policy->enabled || (int) $policy->notice_version !== $journey->policy_version) {
            return 'policy_changed';
        }

        return 'active';
    }

    public function compatible(ShoppingJourney $journey, array $principal): bool
    {
        return $journey->actor_kind === ShoppingMeasurementActor::ANONYMOUS->value || ($journey->actor_kind === $principal['kind']->value && hash_equals((string) $journey->actor_hash, $principal['hash']));
    }

    private function invalidate(ShoppingJourney $journey): void
    {
        DB::transaction(function () use ($journey): void {
            $this->repo->lockTenant((int) $journey->tenant_id);
            $j = $this->repo->journey((int) $journey->tenant_id, (int) $journey->id, true);
            if ($j && $j->context_invalidated_at === null) {
                $j->update(['context_invalidated_at' => now()->utc()]);
            }
        });
    }

    private function validToken(#[\SensitiveParameter] string $token): bool
    {
        return strlen($token) === 64 && ctype_xdigit($token);
    }

    private function scope(int $tenantId): void
    {
        abort_unless($tenantId > 0 && $this->tenant->id() === $tenantId, 404);
    }

    public function cleanup(): void
    {
        $this->repo->cleanup();
    }
}
