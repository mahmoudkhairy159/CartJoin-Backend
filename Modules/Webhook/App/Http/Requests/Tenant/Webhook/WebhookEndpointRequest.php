<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests\Tenant\Webhook;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Modules\Webhook\App\Exceptions\UnsafeWebhookUrlException;
use Modules\Webhook\App\Services\SubscriberUrlValidator;
use Modules\Webhook\App\Support\WebhookEventCatalog;
use Throwable;

abstract class WebhookEndpointRequest extends FormRequest
{
    protected function endpointRules(string $presence): array
    {
        return [
            'tenant_id' => ['prohibited'],
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'url' => [$presence, 'string', 'max:2048', 'url:https'],
            'events' => [$presence, 'array', 'min:1'],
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
            if ($this->missing('url') || $validator->errors()->has('url')) {
                return;
            }

            try {
                app(SubscriberUrlValidator::class)->validate((string) $this->input('url'));
            } catch (UnsafeWebhookUrlException $exception) {
                $validator->errors()->add('url', $exception->getMessage());
            } catch (Throwable $exception) {
                Log::warning('Webhook destination validation failed.', ['exception_type' => $exception::class]);
                $validator->errors()->add('url', __('webhook::app.errors.unresolved-host'));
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
