<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class OwnerSetupChallengeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'reference' => ['required', 'uuid'],
            'phone' => ['required', 'string', 'regex:/^\+?\d{10,15}$/'],
        ];
    }
}
