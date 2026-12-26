<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

abstract class PlanListRequest extends SubscriptionPageRequest
{
    private const FLAGS = ['marketplace_enabled', 'is_active', 'is_published', 'is_test'];

    public function validationData(): array
    {
        $data = parent::validationData();
        if (is_string($data['search'] ?? null)) {
            $data['search'] = mb_substr(trim($data['search']), 0, 100);
        }
        foreach ([...self::FLAGS, 'acquirable', 'group_family'] as $key) {
            // Retain Laravel's query-string boolean vocabulary, but never turn junk into false.
            if (isset($data[$key]) && is_string($data[$key]) && $data[$key] !== '') {
                $data[$key] = filter_var($data[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $data[$key];
            }
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['nullable', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'max:100'],
            'currency_code' => ['nullable', 'string', 'max:3'],
            'id' => ['sometimes', 'integer', 'min:1'],
            ...array_fill_keys(self::FLAGS, ['sometimes', 'boolean']),
        ];
    }

    public function filters(): array
    {
        $filters = array_filter(
            $this->safe()->only(['search', 'slug', 'currency_code', 'id', ...self::FLAGS]),
            static fn ($value) => $value !== null && $value !== '',
        );
        foreach (['id', ...self::FLAGS] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = (int) $filters[$key];
            }
        }

        return $filters;
    }
}
