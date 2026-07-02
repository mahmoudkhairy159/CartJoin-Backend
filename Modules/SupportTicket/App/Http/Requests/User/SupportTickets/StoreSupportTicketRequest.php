<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Requests\User\SupportTickets;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SupportTicket\App\Enums\SupportTicketPriority;

class StoreSupportTicketRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'priority' => ['nullable', Rule::in(SupportTicketPriority::values())],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
        ];
    }
}
