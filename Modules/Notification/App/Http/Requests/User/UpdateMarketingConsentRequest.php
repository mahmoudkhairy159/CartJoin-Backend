<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\User;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Notification\App\Services\CustomerMarketingConsentService;

final class UpdateMarketingConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'purpose' => ['required', Rule::in(array_keys(CustomerMarketingConsentService::PURPOSES))],
            'channel' => ['required', Rule::in(array_keys(CustomerMarketingConsentService::CHANNELS))],
            'granted' => ['required', 'boolean'],
            'notice_version' => ['required', Rule::in([CustomerMarketingConsentService::NOTICE_VERSION])],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(['errors' => $validator->errors(), 'message' => 'Validation failed', 'statusCode' => 422], 422));
    }
}
