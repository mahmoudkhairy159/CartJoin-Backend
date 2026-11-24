<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\SupportTicket\App\Services\SupportTicketAttachments;

class SupportTicketConversationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'visibility' => ['sometimes', Rule::in([1, 2])],
            'version' => ['sometimes', 'integer', 'min:1'],
            ...self::attachmentRules(),
        ];
    }

    public static function attachmentRules(): array
    {
        return [
            'attachments' => ['sometimes', 'array', 'list', 'max:'.SupportTicketAttachments::MAX_FILES],
            'attachments.*' => ['required', 'file', 'mimetypes:'.implode(',', SupportTicketAttachments::MIME_TYPES), 'max:'.SupportTicketAttachments::MAX_KIB],
        ];
    }
}
