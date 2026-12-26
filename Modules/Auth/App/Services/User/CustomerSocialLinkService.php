<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Auth\App\Contracts\User\CustomerSocialLinkInterface;
use Modules\Auth\App\Contracts\VerifiedCustomerSocialLinkRepositoryInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Models\User;

final readonly class CustomerSocialLinkService implements CustomerSocialLinkInterface
{
    public function __construct(
        private VerifiedCustomerSocialLinkRepositoryInterface $links,
        private UserRepositoryInterface $users,
        private AuditLogServiceInterface $audit,
    ) {}

    public function status(User $user): array
    {
        return ['available' => $this->enabled(), 'linked' => $this->links->forUser((int) $user->id) !== null];
    }

    public function start(User $user, #[\SensitiveParameter] string $password): array
    {
        abort_unless($this->enabled(), 503);
        $this->checkPassword($user, $password);
        abort_unless($user->email_verified_at !== null && $user->email, 409);
        abort_if($this->links->forUser((int) $user->id) !== null, 409);

        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(48));
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        Cache::put($this->key($state), [
            'user_id' => (int) $user->id,
            'version' => (int) $user->token_version,
            'verifier' => $verifier,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ], now()->addMinutes(5));

        return ['state' => $state, 'authorization_url' => 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.link_redirect'),
            'response_type' => 'code',
            'scope' => 'openid email',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986)];
    }

    public function receive(#[\SensitiveParameter] string $state, #[\SensitiveParameter] string $code): void
    {
        abort_unless($this->enabled(), 503);
        $key = $this->key($state);
        $flow = Cache::lock($key.':lock', 30)->block(3, function () use ($key) {
            $pending = Cache::get($key);
            if (is_array($pending) && isset($pending['verifier'])) {
                Cache::forget($key);

                return $pending;
            }

            return null;
        });
        abort_unless(is_array($flow) && isset($flow['verifier']) && $flow['expires_at'] > now()->timestamp, 404);

        try {
            $token = Http::asForm()->timeout(8)->withoutRedirecting()->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => config('services.google.link_redirect'),
                'code_verifier' => $flow['verifier'],
                'grant_type' => 'authorization_code',
            ])->throw()->json('access_token');
            if (! is_string($token) || $token === '') {
                abort(422);
            }
            $identity = Http::withToken($token)->timeout(8)->withoutRedirecting()
                ->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
        } catch (HttpClientException) {
            abort(422);
        }
        abort_unless(is_array($identity) && ($identity['email_verified'] ?? false) === true
            && is_string($identity['sub'] ?? null) && preg_match('/^[0-9]{1,255}$/D', $identity['sub'])
            && is_string($identity['email'] ?? null) && filter_var($identity['email'], FILTER_VALIDATE_EMAIL), 422);

        unset($flow['verifier']);
        $flow['subject_hash'] = hash('sha256', $identity['sub']);
        $flow['email_hash'] = hash('sha256', mb_strtolower(trim($identity['email'])));
        $seconds = $flow['expires_at'] - now()->timestamp;
        if ($seconds > 0) {
            Cache::put($key, $flow, $seconds);
        }
    }

    public function confirm(User $user, #[\SensitiveParameter] string $state): void
    {
        abort_unless($this->enabled(), 503);
        $key = $this->key($state);
        Cache::lock($key.':lock', 30)->block(3, function () use ($key, $user): void {
            $flow = Cache::get($key);
            abort_unless(is_array($flow) && $flow['user_id'] === (int) $user->id
                && $flow['version'] === (int) $user->token_version && $flow['expires_at'] > now()->timestamp, 404);
            abort_unless(isset($flow['subject_hash'], $flow['email_hash']), 409);

            try {
                DB::transaction(function () use ($user, $flow): void {
                    $actor = $this->lockCurrent($user);
                    abort_unless($actor->email_verified_at !== null
                        && hash_equals($flow['email_hash'], hash('sha256', mb_strtolower(trim((string) $actor->email)))), 422);
                    $link = $this->links->link((int) $actor->id, $flow['subject_hash']);
                    $this->audit->recordTransactional(null, 'customer.google_linked', $link, [], $actor);
                }, 3);
            } catch (UniqueConstraintViolationException) {
                abort(409);
            }
            Cache::forget($key);
        });
    }

    public function unlink(User $user, #[\SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($user, $password): void {
            $actor = $this->lockCurrent($user);
            $this->checkPassword($actor, $password);
            if ($link = $this->links->forUser((int) $actor->id)) {
                $this->audit->recordTransactional(null, 'customer.google_unlinked', $link, [], $actor);
                $this->links->removeOwned((int) $actor->id, $link);
            }
        }, 3);
    }

    private function lockCurrent(User $user): User
    {
        $actor = $this->users->lockCentralCustomer((int) $user->id);
        abort_unless($actor && $actor->is_active && ! $actor->blocked && ! $actor->is_guest
            && ! $actor->must_change_password && $actor->token_version === $user->token_version, 401);

        return $actor;
    }

    private function checkPassword(User $user, #[\SensitiveParameter] string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('validation.current_password')]);
        }
    }

    private function key(string $state): string
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $state) === 1, 404);

        return 'customer-google-link:'.hash('sha256', $state);
    }

    private function enabled(): bool
    {
        return (bool) config('auth.customer_google_link_enabled')
            && filled(config('services.google.client_id')) && filled(config('services.google.client_secret'))
            && parse_url((string) config('services.google.link_redirect'), PHP_URL_SCHEME) === 'https';
    }
}
