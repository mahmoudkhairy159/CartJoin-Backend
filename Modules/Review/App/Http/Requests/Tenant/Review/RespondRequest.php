<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Tenant\Review;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class RespondRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:3000'],
        ];
    }
}
