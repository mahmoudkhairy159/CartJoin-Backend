<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\User\Review;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * REQ-071-001 — `order_item_id` is required: a review must be backed by a
 * delivered order line owned by the submitting user. `tenant_id`, `user_id`
 * and `product_id` come from route/context, never the body.
 */
class StoreReviewRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'order_item_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
