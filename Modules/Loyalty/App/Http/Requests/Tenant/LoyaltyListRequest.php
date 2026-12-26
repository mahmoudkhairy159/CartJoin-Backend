<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyAdjustmentStatus;
use Modules\Loyalty\App\Http\Requests\Tenant\Concerns\FormatsValidationErrors;

final class LoyaltyListRequest extends FormRequest
{
    use FormatsValidationErrors;

    public function rules(): array
    {
        $pagination = [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];

        return $pagination + match (true) {
            $this->routeIs('tenant-api.loyalty.accounts.index') => [
                'status' => ['nullable', 'integer', Rule::enum(LoyaltyAccountStatus::class)],
                'tierId' => ['nullable', 'integer', 'min:1'],
                'tier_id' => ['nullable', 'integer', 'min:1'],
            ],
            $this->routeIs('tenant-api.loyalty.adjustments.index') => [
                'status' => ['nullable', 'integer', Rule::enum(LoyaltyAdjustmentStatus::class)],
            ],
            default => [],
        };
    }
}
