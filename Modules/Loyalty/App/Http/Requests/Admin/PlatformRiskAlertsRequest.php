<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;

final class PlatformRiskAlertsRequest extends PlatformScopeRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            'status' => ['nullable', 'integer', Rule::enum(LoyaltyRiskAlertStatus::class)],
        ];
    }
}
