<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;

abstract class WebhookListRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Keep legacy snake_case aliases without forwarding arbitrary filter names.
        foreach (['tenantId', 'tenantWebhookId', 'eventType', 'deliveryId', 'isActive', 'dateRange'] as $key) {
            $snake = Str::snake($key);
            if ($this->missing($key) && $this->has($snake)) {
                $this->merge([$key => $this->input($snake)]);
            }
        }
        $status = $this->input('status');
        if (is_string($status)) {
            $this->merge(['status' => strtoupper($status)]);
        }
    }

    public function rules(): array
    {
        $pagination = [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
        if ($this->routeIs('*.webhooks.deliveries.reconciliation', '*.webhooks.deliveries.metrics')) {
            return $pagination;
        }

        $common = $pagination + [
            'search' => ['nullable', 'string'],
            'dateRange' => ['nullable', 'array', 'list', 'size:2'],
            'dateRange.*' => ['required', 'date'],
        ];
        if ($this->routeIs('*.webhooks.deliveries.index')) {
            return $common + [
                'eventType' => ['nullable', 'string'],
                'deliveryId' => ['nullable', 'string'],
                'status' => ['bail', 'nullable', Rule::in([
                    ...TenantWebhookDeliveryStatus::getNames(),
                    ...TenantWebhookDeliveryStatus::getValues(),
                ])],
            ];
        }

        return $common + [
            'event' => ['nullable', 'string'],
            'isActive' => ['nullable', 'boolean'],
            'blocked' => ['nullable', 'boolean'],
            'disabled' => ['nullable', 'boolean'],
        ];
    }

    public function filters(): array
    {
        return $this->safe()->except(['page', 'per_page']);
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(), 'message' => __('webhook::app.validation-failed'), 'statusCode' => 422,
        ], 422));
    }
}
