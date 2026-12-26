<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Requests;

use App\Support\ListDateRange;
use Illuminate\Validation\Validator;

/**
 * The resource declares its accepted keys once. The guard excludes ownership
 * keys before validation, then the controller applies trusted workspace data.
 */
abstract class ResourceIndexRequest extends ListQueryRequest
{
    protected const CONTEXT_KEYS = [];

    private const FLAGS = [
        'active', 'attentionOnly', 'blocked', 'deletedByUser', 'expired', 'firstOrderOnly',
        'isActive', 'isDefault', 'isFeatured', 'isFilterable', 'isOwner', 'isRequired',
        'isVerified', 'supportsLabels', 'supportsTracking', 'verified',
    ];

    public function validationData(): array
    {
        $data = parent::validationData();
        $controller = $this->route()->getControllerClass();
        foreach ($controller::MULTI_ID_FILTERS as $key) {
            if (is_string($data[$key] ?? null) && str_contains($data[$key], ',')) {
                $data[$key] = array_map('trim', explode(',', $data[$key]));
            }
        }
        foreach (self::FLAGS as $key) {
            if (is_string($data[$key] ?? null) && in_array($data[$key], ['true', 'false'], true)) {
                $data[$key] = $data[$key] === 'true' ? '1' : '0';
            }
        }

        return $data;
    }

    public function rules(): array
    {
        $controller = $this->route()->getControllerClass();
        $rules = parent::rules() + [
            'sortBy' => ['nullable', 'string', 'max:128'],
            'sortDirection' => ['nullable', 'string', 'max:16'],
        ];

        if ($this->route()->getActionMethod() === 'listDropdown') {
            $rules['id'] = ['nullable', 'integer', 'min:0'];
        }

        foreach (array_diff($controller::INDEX_FILTERS, static::CONTEXT_KEYS) as $key) {
            if (isset($rules[$key])) {
                continue;
            }
            if (in_array($key, ['dateRange', 'createdBetween'], true)) {
                $rules += ListDateRange::rules($key);
            } elseif (in_array($key, ['valueRange', 'priceRange'], true)) {
                $rules[$key] = ['sometimes', 'array', 'list', 'size:2'];
                $rules[$key.'.*'] = ['required', 'numeric'];
            } elseif (in_array($key, $controller::MULTI_ID_FILTERS, true) && is_array($this->validationData()[$key] ?? null)) {
                $rules[$key] = ['array', 'list'];
                $rules[$key.'.*'] = ['required', 'integer', 'min:1'];
            } elseif (in_array($key, self::FLAGS, true)) {
                $rules[$key] = ['nullable', 'boolean'];
            } elseif (str_ends_with($key, 'Id') || in_array($key, ['createdBy', 'updatedBy', 'deletedBy', 'minQty'], true)) {
                $rules[$key] = ['nullable', 'integer', 'min:0'];
            } else {
                $rules[$key] = ['nullable', 'string', 'max:2048'];
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [...parent::after(), static function (Validator $validator): void {
            if (isset($validator->getRules()['createdBetween'])) {
                ListDateRange::validate($validator, 'createdBetween');
            }
        }];
    }
}
