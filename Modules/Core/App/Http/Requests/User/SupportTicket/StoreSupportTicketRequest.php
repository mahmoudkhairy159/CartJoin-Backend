<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\User\SupportTicket;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreSupportTicketRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
        ];
    }
}
