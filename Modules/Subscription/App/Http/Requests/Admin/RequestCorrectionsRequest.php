<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests\Admin;

final class RequestCorrectionsRequest extends ApplicationReviewRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'review_notes' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }
}
