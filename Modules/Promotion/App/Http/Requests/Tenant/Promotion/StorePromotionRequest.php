<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Http\Requests\Tenant\Promotion;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Promotion\App\Enums\PromotionStatus;

class StorePromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:100'],
            'status' => ['nullable', 'integer', 'in:'.implode(',', PromotionStatus::getValues())],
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

        // Default is_stackable to true if not provided.
        if (! $this->has('is_stackable')) {
            $this->merge(['is_stackable' => true]);
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('promotion::app.validation-error-message'),
            'statusCode' => 422,
        ], 422));
    }
}
