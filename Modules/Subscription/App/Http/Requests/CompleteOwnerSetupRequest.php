<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Modules\Auth\App\Rules\StrongPasswordRule;

final class CompleteOwnerSetupRequest extends OwnerSetupChallengeRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', new StrongPasswordRule],
        ];
    }
}
