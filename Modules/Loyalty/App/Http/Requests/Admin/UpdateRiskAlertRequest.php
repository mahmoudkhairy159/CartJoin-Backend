<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Loyalty\App\Http\Requests\Tenant\Concerns\FormatsValidationErrors;

final class UpdateRiskAlertRequest extends FormRequest
{
    use FormatsValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'integer', Rule::in([
                LoyaltyRiskAlertStatus::INVESTIGATING->value,
                LoyaltyRiskAlertStatus::RESOLVED->value,
                LoyaltyRiskAlertStatus::DISMISSED->value,
            ])],
            'reason' => ['required', 'string', 'between:10,255'],
            'tenant_id' => ['prohibited'],
        ];
    }
}
