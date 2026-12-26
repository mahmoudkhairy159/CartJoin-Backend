<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests\Admin;

final class RejectApplicationRequest extends ApplicationReviewRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'revision' => ['sometimes', 'integer', 'min:1'],
            'review_notes' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }
}
