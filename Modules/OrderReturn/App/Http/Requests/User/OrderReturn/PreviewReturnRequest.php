<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\User\OrderReturn;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * A read-only "what would I get back?" probe.
 *
 * `lines` is optional here, unlike on create: an empty payload is the
 * documented way to ask about the whole order (ReturnService::checkEligibility
 * expands `[]` to every line).
 */
class PreviewReturnRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'lines' => ['nullable', 'array'],
            'lines.*.order_item_id' => ['required', 'integer', 'distinct:strict'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
