<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;

class SupportTicketActionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            ...match ($this->route()?->getActionMethod()) {
                'transition' => ['status' => ['required', Rule::in(SupportTicketStatus::values())]],
                'assign' => [
                    'assigned_id' => ['present', 'nullable', 'integer', 'min:1'],
                    'assigned_type' => ['sometimes', 'nullable', Rule::in(['admin', 'tenant_admin'])],
                ],
                'markRead' => ['last_message_id' => ['required', 'integer', 'min:1']],
                default => [],
            },
            'reason' => [in_array($this->route()?->getActionMethod(), ['escalate', 'routeLegacy'], true) ? 'required' : 'nullable', 'string', 'max:1000'],
            'version' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
