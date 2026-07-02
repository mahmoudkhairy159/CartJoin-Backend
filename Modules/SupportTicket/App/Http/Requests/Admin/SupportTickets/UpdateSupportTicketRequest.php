<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Requests\Admin\SupportTickets;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SupportTicket\App\Enums\SupportTicketPriority;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;

class UpdateSupportTicketRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'subject' => ['sometimes', 'string', 'max:255'],
            'response' => ['sometimes', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(SupportTicketStatus::values())],
            'priority' => ['sometimes', Rule::in(SupportTicketPriority::values())],
            'assigned_id' => ['nullable', 'integer'],
            'assigned_type' => ['nullable', 'string'],
        ];
    }
}
