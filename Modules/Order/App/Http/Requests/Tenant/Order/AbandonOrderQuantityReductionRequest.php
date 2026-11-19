<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class AbandonOrderQuantityReductionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:0'],
            'command_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
