<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Vendor\Review;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class VendorAnswerQuestionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'answer' => ['required', 'string', 'max:3000'],
        ];
    }
}
