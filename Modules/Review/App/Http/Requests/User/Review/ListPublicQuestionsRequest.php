<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\User\Review;

use Illuminate\Support\Arr;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListPublicQuestionsRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['page', 'per_page']);
    }
}
