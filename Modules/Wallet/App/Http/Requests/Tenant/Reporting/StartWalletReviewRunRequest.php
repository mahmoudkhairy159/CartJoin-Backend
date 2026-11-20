<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Reporting;

use Illuminate\Support\Str;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class StartWalletReviewRunRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['request_key' => ['bail', 'required', 'string', 'max:80', function ($attribute, $value, $fail) {
            if (! Str::isUuid($value) && ! preg_match('/^daily:\d{4}-\d{2}-\d{2}$/D', $value)) {
                $fail(__('validation.uuid', ['attribute' => $attribute]));
            }
        }]];
    }
}
