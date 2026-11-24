<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests\Tenant\Webhook;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Webhook\App\Support\WebhookSignatures;

final class RotateWebhookSecretRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'secret' => ['prohibited'],
            'overlap_hours' => ['sometimes', 'integer', 'min:0', 'max:'.WebhookSignatures::MAX_OVERLAP_HOURS],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(), 'message' => __('webhook::app.validation-failed'), 'statusCode' => 422,
        ], 422));
    }
}
