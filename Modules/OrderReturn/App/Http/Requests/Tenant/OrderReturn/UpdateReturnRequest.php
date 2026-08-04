<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Internal notes only.
 *
 * `status` is `prohibited` rather than merely unlisted: ReturnService::
 * transition() is the one writer of status (REQ-053-002), and a client that
 * tries to set it here must be told it was refused, not have it dropped.
 */
class UpdateReturnRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['prohibited'],
        ];
    }
}
