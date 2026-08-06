<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\User\Review;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreQuestionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}
