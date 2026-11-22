<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Tenant\Review;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateReviewSettingsRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'review_auto_approve' => ['required', 'boolean'],
            'review_inbox_invitations' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
