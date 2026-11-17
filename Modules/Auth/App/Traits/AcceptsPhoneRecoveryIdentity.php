<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use App\Support\PhoneNormalizer;

trait AcceptsPhoneRecoveryIdentity
{
    protected function prepareForValidation(): void
    {
        // Keep the legacy wire key for existing clients while accepting phone-first clients.
        $identity = $this->input('identity', $this->input('phone', $this->input('email')));
        if (is_string($identity)) {
            $this->merge(['email' => PhoneNormalizer::normalizePhone($identity) ?? trim($identity)]);
        }
    }
}
