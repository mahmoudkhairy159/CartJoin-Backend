<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Admin\SupportTicket;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Enums\SupportTicketStatus;

class UpdateSupportTicketRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'response' => ['required', 'string', 'max:5000'],
            'status' => ['required', Rule::in(SupportTicketStatus::values())],
        ];
    }
}
