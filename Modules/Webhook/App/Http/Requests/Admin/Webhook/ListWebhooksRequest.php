<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests\Admin\Webhook;

use Modules\Webhook\App\Http\Requests\WebhookListRequest;

final class ListWebhooksRequest extends WebhookListRequest
{
    public function rules(): array
    {
        $rules = parent::rules() + ['tenantId' => ['nullable', 'integer', 'min:1']];
        if ($this->routeIs('*.webhooks.deliveries.index')) {
            $rules['tenantWebhookId'] = ['nullable', 'integer', 'min:1'];
        }

        return $rules;
    }
}
