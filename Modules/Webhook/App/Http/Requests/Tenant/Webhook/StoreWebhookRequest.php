<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests\Tenant\Webhook;

final class StoreWebhookRequest extends WebhookEndpointRequest
{
    public function rules(): array
    {
        return $this->endpointRules('required');
    }
}
