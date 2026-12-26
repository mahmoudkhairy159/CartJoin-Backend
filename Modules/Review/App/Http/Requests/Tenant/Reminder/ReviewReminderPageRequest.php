<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\Tenant\Reminder;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Arr;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Review\App\Contracts\ReviewReminderOperationsInterface;

final class ReviewReminderPageRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['page', 'per_page']);
    }

    protected function failedValidation(Validator $validator): void
    {
        // Valid detail reads already check ownership. Preserve their 404 on malformed pages too.
        $reminder = $this->route('reminder');
        if ($reminder !== null) {
            app(ReviewReminderOperationsInterface::class)->assertVisible(
                app(TenantContextInterface::class)->id() ?? abort(404),
                (int) $reminder,
            );
        }

        parent::failedValidation($validator);
    }
}
