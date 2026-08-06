<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests\Tenant\Webhook;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

final class RotateWebhookSecretRequest extends FormRequest
{
    public function rules(): array
    {
        return ['tenant_id' => ['prohibited'], 'secret' => ['prohibited']];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(), 'message' => __('webhook::app.validation-failed'), 'statusCode' => 422,
        ], 422));
    }
}
