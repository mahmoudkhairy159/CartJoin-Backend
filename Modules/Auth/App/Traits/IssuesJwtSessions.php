<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use Exception;
use Illuminate\Support\Facades\Auth;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;

/**
 * Shared session-issuing behaviour for the four guard-specific AuthServices.
 *
 * SEC-011 — the access token is deliberately short lived (`JWT_TTL`, one hour
 * by default) and is renewed against the longer refresh window
 * (`JWT_REFRESH_TTL`, fourteen days). A stolen access token is therefore only
 * useful until it expires, instead of for the thirty days the previous
 * configuration allowed.
 *
 * Because the access token now expires while an administrator is still working,
 * `refresh` must accept a token that has passed `exp` but is still inside the
 * refresh window. That means it cannot sit behind `auth:<guard>`, which rejects
 * expired tokens outright — so the token-version (`tkv`) revocation check that
 * middleware normally performs is re-applied explicitly here. Without that,
 * removing the middleware would let a token revoked by a password change,
 * block, or deactivation be renewed indefinitely.
 */
trait IssuesJwtSessions
{
    /**
     * Lifetime of an issued access token, in minutes.
     */
    protected function accessTokenMinutes(): int
    {
        return (int) Auth::factory()->getTTL();
    }

    /**
     * How long a token may still be exchanged for a new one, in minutes.
     *
     * Clients use this to tell "my access token expired, renew it" apart from
     * "this session is over, sign in again".
     */
    protected function refreshWindowMinutes(): int
    {
        return (int) config('jwt.refresh_ttl');
    }

    /**
     * @return array{token: string, expires_in_minutes: int, refresh_expires_in_minutes: int}
     */
    protected function tokenPayload(string $token): array
    {
        return [
            'token' => $token,
            'expires_in_minutes' => $this->accessTokenMinutes(),
            'refresh_expires_in_minutes' => $this->refreshWindowMinutes(),
        ];
    }

    /**
     * Exchange the request's token — expired or not — for a fresh one.
     *
     * @return array{token: string, expires_in_minutes: int, refresh_expires_in_minutes: int}
     *
     * @throws Exception 401 when the token is unusable, beyond the refresh
     *                   window, or was revoked by a token-version bump.
     */
    protected function refreshSession(string $guard): array
    {
        try {
            $token = Auth::guard($guard)->refresh();
        } catch (JWTException $e) {
            // Missing, malformed, blacklisted, or past the refresh window.
            throw new Exception($e->getMessage(), 401, $e);
        }

        // `refresh()` carries the original `tkv` claim across, so resolving the
        // actor through the versioned guard re-runs the revocation check the
        // auth middleware would have done.
        $actor = Auth::guard($guard)->setToken($token)->user();

        if ($actor === null) {
            try {
                Auth::guard($guard)->setToken($token)->invalidate();
            } catch (JWTException) {
                // Already unusable; nothing further to revoke.
            }

            throw new Exception('Token has been revoked.', 401);
        }

        return $this->tokenPayload($token);
    }
}
