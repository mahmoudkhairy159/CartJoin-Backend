<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Tenant\Review;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class RejectReviewRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
