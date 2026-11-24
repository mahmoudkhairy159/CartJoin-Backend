<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class QueueAuditExportRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'tenantId' => ['sometimes', 'integer', 'min:1'],
            'event' => ['sometimes', 'string', 'max:150'],
            'subjectType' => ['sometimes', 'string', 'max:150'],
            'subjectId' => ['sometimes', 'integer', 'min:1'],
            'causerType' => ['sometimes', 'string', 'max:150'],
            'causerId' => ['sometimes', 'integer', 'min:1'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
