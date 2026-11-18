<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Http\Requests\Tenant\Promotion;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Promotion\App\Enums\PromotionStatus;

class UpdatePromotionRequest extends BaseFormRequest
{
    use ValidatesPromotionPayloads;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', 'string', 'max:100'],
            // `active` is deliberately absent: going live must run
            // REQ-046-002's overlap validation via POST /promotions/{id}/activate.
            // Ending or cancelling a promotion is a plain update.
            'status' => ['nullable', 'integer', 'in:'.implode(',', [
                PromotionStatus::DRAFT->value,
                PromotionStatus::ENDED->value,
                PromotionStatus::CANCELLED->value,
            ])],
            'priority' => ['nullable', 'integer', 'min:0'],
            'is_stackable' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'rules' => ['nullable', 'array'],
            'rules.*.condition_type' => ['required_with:rules', 'string', 'max:100'],
            'rules.*.payload_json' => ['nullable', 'array'],
            'rewards' => ['nullable', 'array'],
            'rewards.*.reward_type' => ['required_with:rewards', 'string', 'max:100'],
            'rewards.*.payload_json' => ['nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.in' => __('promotion::app.promotions.status-activate-via-endpoint'),
        ];
    }
}
