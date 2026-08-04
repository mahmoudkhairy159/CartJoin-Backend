<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ApproveReturnRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
