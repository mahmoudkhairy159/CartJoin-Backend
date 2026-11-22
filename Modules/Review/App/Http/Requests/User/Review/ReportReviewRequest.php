<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Requests\User\Review;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Review\App\Enums\ReviewReportReason;

final class ReportReviewRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'integer', Rule::enum(ReviewReportReason::class)]];
    }
}
