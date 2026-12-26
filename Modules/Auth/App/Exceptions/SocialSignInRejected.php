<?php

declare(strict_types=1);

namespace Modules\Auth\App\Exceptions;

use RuntimeException;
use Throwable;

/** Only these localized reasons may be shown to a customer. */
final class SocialSignInRejected extends RuntimeException
{
    private function __construct(string $key, ?Throwable $previous = null)
    {
        parent::__construct(__($key), 422, $previous);
    }

    public static function invalidToken(Throwable $cause): self
    {
        return new self('auth::app.user.social.invalid_token', $cause);
    }

    public static function emailRequired(): self
    {
        return new self('auth::app.user.social.email_required');
    }

    public static function existingAccount(): self
    {
        return new self('auth::app.user.social.existing_account');
    }
}
