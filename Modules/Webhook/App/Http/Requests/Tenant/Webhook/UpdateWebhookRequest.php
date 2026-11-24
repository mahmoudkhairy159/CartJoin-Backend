<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests\Tenant\Webhook;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Webhook\App\Services\SubscriberUrlValidator;
use Modules\Webhook\App\Support\WebhookEventCatalog;
use Throwable;

final class UpdateWebhookRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'url' => ['sometimes', 'string', 'max:2048', 'url:https'],
            'events' => ['sometimes', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'distinct', Rule::in(WebhookEventCatalog::SUBSCRIBABLE)],
            'is_active' => ['sometimes', 'integer', Rule::in([0, 1])],
            'secret' => ['prohibited'],
            'blocked_at' => ['prohibited'],
            'failure_started_at' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->has('url') || $validator->errors()->has('url')) {
                return;
            }
            try {
                app(SubscriberUrlValidator::class)->validate((string) $this->input('url'));
            } catch (Throwable $exception) {
                $validator->errors()->add('url', $exception->getMessage());
            }
        }];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(), 'message' => __('webhook::app.validation-failed'), 'statusCode' => 422,
        ], 422));
    }
}
