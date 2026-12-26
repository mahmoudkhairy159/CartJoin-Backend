<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Requests\Tenant\Webhook;

use Modules\Webhook\App\Http\Requests\WebhookListRequest;

final class ListWebhooksRequest extends WebhookListRequest
{
    public function rules(): array
    {
        // Scope comes from the authenticated workspace and the route's webhook.
        return parent::rules();
    }
}
