<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Database\Eloquent\Model;

/**
 * Shared JWT session-invalidation mechanism for actor models (Admin,
 * TenantAdmin, VendorAdmin, User). Every issued JWT carries the actor's
 * `token_version` as a custom claim; `Modules\Auth\App\Http\Middleware\EnsureTokenIsCurrent`
 * rejects any request whose claim no longer matches the persisted column.
 *
 * Bumping `token_version` therefore revokes every previously issued token
 * for that actor in one write, regardless of which module/controller
 * triggered the mutation — this is what makes block/deactivate/delete/
 * password-change/role-change effective immediately instead of only at
 * token expiry.
 *
 * @mixin Model
 *
 * @property int|null $token_version
 *
 * @method static void updating(\Closure(Model): void $callback)
 * @method bool saveQuietly(array $options = [])
 */
trait HasTokenVersion
{
    protected static function bootHasTokenVersion(): void
    {
        static::updating(function (Model $model): void {
            /** @var Model&self $model */
            if ($model->isDirty($model->tokenVersionRevokingAttributes()) && ! $model->isDirty('token_version')) {
                $model->setAttribute(
                    'token_version',
                    ((int) ($model->getOriginal('token_version') ?? 1)) + 1
                );
            }
        });
    }

    /**
     * Attributes whose change must invalidate all previously issued tokens.
     * Models may override to add guard-specific fields (e.g. role_id).
     *
     * @return list<string>
     */
    protected function tokenVersionRevokingAttributes(): array
    {
        return ['password', 'blocked', 'is_active', 'deleted_by_user_at'];
    }

    /**
     * @return array<string, int>
     */
    public function getJWTCustomClaims(): array
    {
        return ['tkv' => (int) ($this->getAttribute('token_version') ?? 1)];
    }

    /**
     * Explicitly revoke every token issued for this actor (e.g. after an
     * event that isn't a plain attribute change, such as OTP-based reset
     * completing in the same request that also clears lockout counters).
     */
    public function revokeTokens(): void
    {
        $this->setAttribute(
            'token_version',
            ((int) ($this->getAttribute('token_version') ?? 1)) + 1
        );
        $this->saveQuietly();
    }
}
