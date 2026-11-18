<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Http\Requests\Tenant\Promotion;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Promotion\App\Enums\PromotionStatus;

class StorePromotionRequest extends BaseFormRequest
{
    use ValidatesPromotionPayloads;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:100'],
            // A promotion is always born a draft: going live has to run
            // REQ-046-002's overlap validation, which only the activate
            // endpoint performs. Accepting `active` here would bypass it.
            'status' => ['nullable', 'integer', 'in:'.PromotionStatus::DRAFT->value],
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

    public function prepareForValidation(): void
    {
        // Default status to draft if not provided.
        if (! $this->has('status')) {
            $this->merge(['status' => PromotionStatus::DRAFT->value]);
        }

        // Default is_stackable to 1 if not provided.
        if (! $this->has('is_stackable')) {
            $this->merge(['is_stackable' => 1]);
        }
    }

    public function messages(): array
    {
        return [
            'status.in' => __('promotion::app.promotions.status-must-be-draft-on-create'),
        ];
    }
}
