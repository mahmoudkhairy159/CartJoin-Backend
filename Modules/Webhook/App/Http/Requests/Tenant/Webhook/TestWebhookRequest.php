<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests\Tenant\Webhook;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Webhook\App\Support\WebhookEventCatalog;

final class TestWebhookRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'event' => ['sometimes', 'string', Rule::in(WebhookEventCatalog::SUBSCRIBABLE)],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(), 'message' => __('webhook::app.validation-failed'), 'statusCode' => 422,
        ], 422));
    }
}
