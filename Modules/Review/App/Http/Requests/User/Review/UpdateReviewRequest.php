<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\User\Review;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Edit-window update of the caller's own review. `status`, `tenant_id`,
 * `user_id`, `product_id` and `order_item_id` are never accepted from the
 * body — the editable surface is rating/title/body only.
 */
class UpdateReviewRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'expected_revision' => ['sometimes', 'required', 'integer', 'min:1'],
            'rating' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
