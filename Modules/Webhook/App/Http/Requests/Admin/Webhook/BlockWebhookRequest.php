<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests\Admin\Webhook;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

final class BlockWebhookRequest extends FormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500'], 'tenant_id' => ['prohibited']];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(), 'message' => __('webhook::app.validation-failed'), 'statusCode' => 422,
        ], 422));
    }
}
