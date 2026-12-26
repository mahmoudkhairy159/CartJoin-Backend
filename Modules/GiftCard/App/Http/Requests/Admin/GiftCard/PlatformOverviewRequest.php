<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\Admin\GiftCard;

use App\Support\FilterKeys;

final class PlatformOverviewRequest extends PlatformReportRequest
{
    public function validationData(): array
    {
        return FilterKeys::normalize(parent::validationData());
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
