<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant\Tier;

final class UpdateTierRequest extends StoreTierRequest
{
    public function rules(): array
    {
        return collect(parent::rules())
            ->map(function (array $rules, string $attribute): array {
                if (str_contains($attribute, '.*.')) {
                    return $rules;
                }

                return array_merge(
                    ['sometimes'],
                    array_values(array_filter($rules, fn ($rule): bool => $rule !== 'required')),
                );
            })
            ->all();
    }
}
