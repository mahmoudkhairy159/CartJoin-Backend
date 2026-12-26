<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests\Admin;

final class ApproveApplicationRequest extends ApplicationReviewRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'plan_id' => ['required', 'integer'],
            'revision' => ['sometimes', 'integer', 'min:1'],
            'review_notes' => ['required', 'string', 'min:10', 'max:1400'],
            'duplicate_override' => ['sometimes', 'string', 'min:10', 'max:500'],
        ];
    }
}
